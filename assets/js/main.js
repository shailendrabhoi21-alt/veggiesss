/**
 * Shantilal & Son's - Storefront JavaScript
 */

(function () {
  const cfg = window.FV_CONFIG || { baseUrl: '/veggies', csrfToken: '' };

  function formatINR(val) {
    return '₹' + Number(val || 0).toFixed(2);
  }

  function showToast(message, isError = false) {
    const wrap = document.getElementById('toastWrap');
    if (!wrap) return;
    const toast = document.createElement('div');
    toast.className = 'toast' + (isError ? ' error' : '');
    toast.textContent = message;
    wrap.appendChild(toast);
    setTimeout(() => toast.remove(), 3200);
  }

  // Mobile menu toggle
  const mobileBtn = document.getElementById('mobileMenuBtn');
  const navLinks = document.getElementById('navLinks');
  const waFloatBtn = document.getElementById('whatsappFloatBtn');

  function setWaFloatHidden(hidden) {
    if (waFloatBtn) waFloatBtn.classList.toggle('is-hidden', Boolean(hidden));
  }

  if (mobileBtn && navLinks) {
    mobileBtn.addEventListener('click', () => {
      const isOpen = navLinks.classList.toggle('open');
      mobileBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
      setWaFloatHidden(isOpen);
    });
    navLinks.querySelectorAll('a').forEach((lnk) => {
      lnk.addEventListener('click', () => {
        navLinks.classList.remove('open');
        mobileBtn.setAttribute('aria-expanded', 'false');
        setWaFloatHidden(false);
      });
    });
    document.addEventListener('click', (e) => {
      if (navLinks.classList.contains('open') && !navLinks.contains(e.target) && !mobileBtn.contains(e.target)) {
        navLinks.classList.remove('open');
        mobileBtn.setAttribute('aria-expanded', 'false');
        setWaFloatHidden(false);
      }
    });
  }

  // Unit pill selector on product cards
  document.addEventListener('click', (e) => {
    const pill = e.target.closest('.unit-pill');
    if (!pill) return;
    const card = pill.closest('.product-card, .product-detail-box');
    if (!card) return;

    card.querySelectorAll('.unit-pill').forEach((p) => p.classList.remove('active'));
    pill.classList.add('active');

    const priceEl = card.querySelector('.js-card-price');
    const unitEl = card.querySelector('.js-card-unit');
    const addBtn = card.querySelector('.js-add-to-cart');

    if (priceEl) priceEl.textContent = formatINR(pill.dataset.price);
    if (unitEl) unitEl.textContent = 'per ' + pill.dataset.label;
    if (addBtn) addBtn.dataset.unit = pill.dataset.unit;
  });

  // Cart Drawer open / close
  const drawer = document.getElementById('cartDrawer');
  const backdrop = document.getElementById('drawerBackdrop');
  const openBtn = document.getElementById('openCartDrawer');
  const closeBtn = document.getElementById('closeCartDrawer');

  function openDrawer() {
    if (!drawer || !backdrop) return;
    if (navLinks) navLinks.classList.remove('open');
    drawer.classList.add('open');
    backdrop.classList.add('open');
    drawer.setAttribute('aria-hidden', 'false');
    setWaFloatHidden(true);
    refreshCart();
  }

  function closeDrawer() {
    if (!drawer || !backdrop) return;
    drawer.classList.remove('open');
    backdrop.classList.remove('open');
    drawer.setAttribute('aria-hidden', 'true');
    setWaFloatHidden(false);
  }

  if (openBtn) openBtn.addEventListener('click', openDrawer);
  if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
  if (backdrop) backdrop.addEventListener('click', closeDrawer);

  let latestCart = null;

  function renderCartDrawer(cart) {
    latestCart = cart;
    const badge = document.getElementById('headerCartBadge');
    if (badge) badge.textContent = cart.item_count || 0;

    const body = document.getElementById('drawerBody');
    const foot = document.getElementById('drawerFoot');
    const hint = document.getElementById('drawerFreeShipHint');
    if (!body || !foot) return;

    if (hint) {
      if (cart.subtotal <= 0) {
        hint.textContent = 'Fresh Sabzi, Fresh Life — add veggies to start';
      } else if (cart.remaining_for_free > 0) {
        hint.textContent = 'Add ' + formatINR(cart.remaining_for_free) + ' more for FREE delivery!';
      } else {
        hint.textContent = '🎉 You unlocked FREE home delivery!';
      }
    }

    if (!cart.items || cart.items.length === 0) {
      body.innerHTML =
        '<div style="text-align:center; padding: 3rem 1rem; color: var(--gray-500);">' +
        '<div style="font-size:2.5rem; margin-bottom:0.5rem;">🧺</div>' +
        '<strong>Your veggie basket is empty</strong>' +
        '<p style="font-size:0.88rem;">Pick fresh seasonal vegetables from our store.</p>' +
        '</div>';
      document.getElementById('drawerSubtotal').textContent = formatINR(0);
      document.getElementById('drawerDelivery').textContent = formatINR(0);
      document.getElementById('drawerTotal').textContent = formatINR(0);
      return;
    }

    body.innerHTML = cart.items
      .map(
        (item) => `
      <div class="drawer-item">
        <img src="${escapeHtml(item.image)}" alt="${escapeHtml(item.name)}">
        <div style="flex:1; min-width:0;">
          <div style="font-weight:700; font-size:0.95rem;">${escapeHtml(item.name)}</div>
          <div style="font-size:0.8rem; color:var(--gray-500);">${escapeHtml(item.unit_label)} &bull; ${formatINR(item.unit_price)}</div>
          <div style="display:flex; align-items:center; justify-content:space-between; margin-top:0.45rem;">
            <div class="qty-stepper">
              <button type="button" class="js-drawer-qty" data-key="${escapeHtml(item.cart_key)}" data-qty="${item.quantity - 1}">−</button>
              <span>${item.quantity}</span>
              <button type="button" class="js-drawer-qty" data-key="${escapeHtml(item.cart_key)}" data-qty="${item.quantity + 1}">+</button>
            </div>
            <strong>${formatINR(item.line_total)}</strong>
          </div>
        </div>
      </div>`
      )
      .join('');

    document.getElementById('drawerSubtotal').textContent = formatINR(cart.subtotal);
    document.getElementById('drawerDelivery').textContent =
      cart.delivery_charge === 0 ? 'FREE' : formatINR(cart.delivery_charge);
    document.getElementById('drawerTotal').textContent = formatINR(cart.grand_total);
  }

  function escapeHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  async function apiCart(payload) {
    const res = await fetch(cfg.baseUrl + '/api/cart.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': cfg.csrfToken,
      },
      body: JSON.stringify(Object.assign({ csrf_token: cfg.csrfToken }, payload)),
    });
    const data = await res.json();
    if (data.cart) renderCartDrawer(data.cart);
    if (!res.ok || !data.ok) {
      throw new Error(data.message || 'Unable to update cart');
    }
    return data;
  }

  async function refreshCart() {
    try {
      const res = await fetch(cfg.baseUrl + '/api/cart.php');
      const data = await res.json();
      if (data.ok && data.cart) renderCartDrawer(data.cart);
    } catch (err) {
      // ignore background error
    }
  }

  // Add to cart click
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('.js-add-to-cart');
    if (!btn) return;
    const productId = Number(btn.dataset.productId);
    const unitCode = btn.dataset.unit;
    const qtyInput = document.getElementById('detailQtyInput');
    const quantity = qtyInput ? Math.max(1, Number(qtyInput.value || 1)) : 1;

    btn.disabled = true;
    try {
      const data = await apiCart({
        action: 'add',
        product_id: productId,
        unit_code: unitCode,
        quantity,
      });
      showToast(data.message || 'Added to basket');
      openDrawer();
    } catch (err) {
      showToast(err.message, true);
    } finally {
      btn.disabled = false;
    }
  });

  // Drawer qty stepper
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('.js-drawer-qty');
    if (!btn) return;
    try {
      await apiCart({
        action: 'update',
        cart_key: btn.dataset.key,
        quantity: Number(btn.dataset.qty),
      });
      if (window.location.pathname.endsWith('/cart.php')) {
        window.location.reload();
      }
    } catch (err) {
      showToast(err.message, true);
    }
  });

  // WhatsApp basket order
  const waBtn = document.getElementById('drawerWhatsappBtn');
  if (waBtn) {
    waBtn.addEventListener('click', () => {
      if (!cfg.whatsappEnabled || !cfg.whatsappNumber) {
        showToast('WhatsApp ordering is currently unavailable.', true);
        return;
      }
      if (!latestCart || !latestCart.items || latestCart.items.length === 0) {
        showToast('Add some vegetables first to order via WhatsApp.', true);
        return;
      }
      const lines = [`Namaste ${cfg.storeName || "Shantilal & Son's"}! Please book my vegetable order:`];
      latestCart.items.forEach((it, idx) => {
        lines.push(`${idx + 1}. ${it.name} (${it.unit_label}) x ${it.quantity} = ${formatINR(it.line_total)}`);
      });
      lines.push(`Subtotal: ${formatINR(latestCart.subtotal)}`);
      lines.push(`Delivery: ${latestCart.delivery_charge === 0 ? 'FREE' : formatINR(latestCart.delivery_charge)}`);
      lines.push(`Total Payable: ${formatINR(latestCart.grand_total)}`);
      const url = `https://wa.me/${cfg.whatsappNumber}?text=${encodeURIComponent(lines.join('\n'))}`;
      window.open(url, '_blank', 'noopener');
    });
  }

  // Expose helper for cart.php page buttons
  window.FV_CART = { apiCart, showToast, refreshCart };
})();
