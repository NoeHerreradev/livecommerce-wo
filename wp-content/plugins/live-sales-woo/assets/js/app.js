/**
 * LiveCommerce Woo — Interactive Frontend Application
 * Active-orders-first live workspace, inline countdowns, clear stock breakdown,
 * collapsible 4-step guide, native <dialog> modals, :user-invalid validation, and @container tables.
 */
(() => {
  'use strict';

  const root = document.getElementById('lsw-app-root');
  if (!root) return;

  const cfg = window.LSW_CONFIG || {};
  const restBase = (cfg.restBase || '/wp-json/live-sales/v1').replace(/\/$/, '');
  const urlParams = new URLSearchParams(window.location.search);
  const browserLang = (navigator.language || '').toLowerCase().startsWith('es') ? 'es' : 'pt';

  const state = {
    lang: localStorage.getItem('lsw_lang') || browserLang,
    portalMode: Boolean(cfg.portalMode || root.dataset.portalMode === '1'),
    portalTab: 'bags',
    portalCustomerId: Number(localStorage.getItem('lsw_portal_cid') || 0),
    portalQuery: '',
    portalData: null,
    view: urlParams.get('view') || root.dataset.initialView || cfg.defaultView || 'live',
    checkoutToken: urlParams.get('token') || urlParams.get('lsw_checkout') || root.dataset.checkoutToken || cfg.token || '',
    guideOpen: null, // null = auto (collapsed when live is active, open otherwise)
    adminTab: 'orders',
    search: '',
    selectedEventId: 0,
    quickCustomerId: 0,
    quickProductKey: '',
    events: [],
    offers: [],
    products: [],
    customers: [],
    liveOrders: [],
    reports: null,
    checkoutOrder: null,
    cart: JSON.parse(localStorage.getItem('lsw_cart') || '[]'),
    lastStoreOrder: null
  };

  function t(key) {
    const dict = (window.LSW_I18N && window.LSW_I18N[state.lang]) || window.LSW_I18N.es;
    return dict[key] || key;
  }

  function formatStockLabel(avail, reserved) {
    const base = `${avail} ${t('availableStock')}`;
    return reserved > 0 ? `${base} · ${reserved} ${t('reservedInLives')}` : base;
  }

  function translateOfferBadge(rawBadge) {
    const normalized = String(rawBadge || '').trim().toLowerCase();
    if (!normalized || normalized.includes('preço') || normalized.includes('precio') || normalized.includes('live price')) {
      return t('badgeLivePrice');
    }
    if (normalized.includes('relâmpago') || normalized.includes('relámpago') || normalized.includes('flash')) {
      return t('badgeFlashOffer');
    }
    return rawBadge;
  }

  function money(val) {
    const num = Number(val || 0);
    return new Intl.NumberFormat(t('currencyLocale'), {
      style: 'currency',
      currency: t('currencyCode'),
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    }).format(num);
  }

  function deliveryOptionText() {
    return `${t('deliveryShort')} (${money(18.9)})`;
  }

  function pickupOptionText() {
    return `${t('pickupShort')} (${t('freeLabel')})`;
  }

  function el(tag, attrs = {}, children = []) {
    const node = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) {
      if (v === null || v === undefined || v === false) continue;
      if (k === 'className') node.className = v;
      else if (k === 'text') node.textContent = String(v);
      else if (k === 'dataset') {
        for (const [dk, dv] of Object.entries(v)) {
          node.dataset[dk] = String(dv);
        }
      } else if (k.startsWith('on') && typeof v === 'function') {
        node.addEventListener(k.slice(2).toLowerCase(), v);
      } else if (v === true) {
        node.setAttribute(k, '');
      } else {
        node.setAttribute(k, String(v));
      }
    }
    const list = Array.isArray(children) ? children : [children];
    for (const child of list) {
      if (child === null || child === undefined || child === false) continue;
      node.append(typeof child === 'string' || typeof child === 'number' ? document.createTextNode(String(child)) : child);
    }
    return node;
  }

  function buildProductSvg(name = '', size = 84) {
    const lower = name.toLowerCase();
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', '0 0 96 96');
    svg.setAttribute('width', String(size));
    svg.setAttribute('height', String(size));
    svg.setAttribute('aria-hidden', 'true');

    const mk = (tag, attrs) => {
      const n = document.createElementNS(ns, tag);
      for (const [k, v] of Object.entries(attrs)) n.setAttribute(k, String(v));
      return n;
    };

    svg.appendChild(mk('ellipse', { cx: 48, cy: 84, rx: 28, ry: 5, fill: 'rgba(15,23,42,0.12)' }));

    if (lower.includes('vestido') || lower.includes('dress')) {
      svg.appendChild(mk('path', {
        d: 'M36 18 L42 26 L54 26 L60 18 L66 24 L58 40 L72 78 Q48 84 24 78 L38 40 L30 24 Z',
        fill: '#e11d48', stroke: '#9f1239', 'stroke-width': 2, 'stroke-linejoin': 'round'
      }));
      svg.appendChild(mk('path', { d: 'M38 40 Q48 44 58 40', fill: 'none', stroke: '#fecdd3', 'stroke-width': 2.5 }));
    } else if (lower.includes('jaqueta') || lower.includes('blazer') || lower.includes('camisa')) {
      svg.appendChild(mk('path', {
        d: 'M30 20 L48 26 L66 20 L78 36 L70 46 L64 40 L64 76 L32 76 L32 40 L26 46 L18 36 Z',
        fill: '#3b82f6', stroke: '#1d4ed8', 'stroke-width': 2, 'stroke-linejoin': 'round'
      }));
      svg.appendChild(mk('line', { x1: 48, y1: 26, x2: 48, y2: 76, stroke: '#bfdbfe', 'stroke-width': 2 }));
    } else if (lower.includes('bolsa') || lower.includes('bag')) {
      svg.appendChild(mk('path', {
        d: 'M34 36 C34 18, 62 18, 62 36',
        fill: 'none', stroke: '#d97706', 'stroke-width': 4, 'stroke-linecap': 'round'
      }));
      svg.appendChild(mk('rect', {
        x: 22, y: 34, width: 52, height: 42, rx: 9,
        fill: '#1e293b', stroke: '#0f172a', 'stroke-width': 2
      }));
      svg.appendChild(mk('path', { d: 'M22 48 L48 56 L74 48', fill: 'none', stroke: '#fbbf24', 'stroke-width': 2.5 }));
      svg.appendChild(mk('circle', { cx: 48, cy: 56, r: 4, fill: '#fbbf24' }));
    } else if (lower.includes('brinco') || lower.includes('kit') || lower.includes('anel')) {
      svg.appendChild(mk('circle', { cx: 36, cy: 50, r: 15, fill: 'none', stroke: '#f59e0b', 'stroke-width': 4.5 }));
      svg.appendChild(mk('circle', { cx: 60, cy: 50, r: 15, fill: 'none', stroke: '#d97706', 'stroke-width': 4.5 }));
      svg.appendChild(mk('polygon', { points: '48,20 53,30 48,36 43,30', fill: '#fde047', stroke: '#ca8a04', 'stroke-width': 1.5 }));
    } else {
      svg.appendChild(mk('rect', {
        x: 26, y: 24, width: 44, height: 50, rx: 10,
        fill: '#6366f1', stroke: '#4338ca', 'stroke-width': 2
      }));
      svg.appendChild(mk('circle', { cx: 48, cy: 49, r: 11, fill: '#eef2ff' }));
    }
    return svg;
  }

  const announcer = el('div', { className: 'lsw-visually-hidden', 'aria-live': 'polite' });
  document.body.append(announcer);

  let toastTimer = null;
  function showToast(msg, type = 'success') {
    const existing = document.querySelector('.lsw-toast');
    if (existing) existing.remove();
    const toast = el('div', { className: 'lsw-toast', dataset: { type }, role: 'status', text: msg });
    document.body.append(toast);
    announcer.textContent = msg;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => toast.remove(), 3800);
  }

  async function api(path, options = {}) {
    const headers = Object.assign({ 'Content-Type': 'application/json' }, options.headers || {});
    if (cfg.nonce) headers['X-WP-Nonce'] = cfg.nonce;
    const res = await fetch(`${restBase}${path}`, {
      method: options.method || 'GET',
      headers,
      body: options.body ? JSON.stringify(options.body) : undefined
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      throw new Error(data.error || data.message || `HTTP ${res.status}`);
    }
    return data;
  }

  function buildPixQrSvg(code) {
    const size = 21;
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', `0 0 ${size} ${size}`);
    svg.setAttribute('width', '128');
    svg.setAttribute('height', '128');
    svg.setAttribute('role', 'img');
    svg.setAttribute('aria-label', 'Pix QR Code');
    svg.style.background = '#ffffff';
    svg.style.borderRadius = '8px';
    svg.style.padding = '6px';
    svg.style.border = '1px solid #dbe3ef';

    let hash = 2166136261;
    for (let i = 0; i < code.length; i++) {
      hash ^= code.charCodeAt(i);
      hash = Math.imul(hash, 16777619);
    }

    const isFinder = (x, y) => {
      const inBox = (bx, by) => x >= bx && x < bx + 7 && y >= by && y < by + 7;
      const borderOrCenter = (lx, ly) =>
        lx === 0 || lx === 6 || ly === 0 || ly === 6 || (lx >= 2 && lx <= 4 && ly >= 2 && ly <= 4);
      if (inBox(0, 0)) return borderOrCenter(x, y);
      if (inBox(size - 7, 0)) return borderOrCenter(x - (size - 7), y);
      if (inBox(0, size - 7)) return borderOrCenter(x, y - (size - 7));
      return null;
    };

    for (let y = 0; y < size; y++) {
      for (let x = 0; x < size; x++) {
        const finder = isFinder(x, y);
        let filled = finder;
        if (filled === null) {
          filled = ((hash ^ (x * 31 + y * 17) ^ code.charCodeAt((x + y) % code.length)) >>> 0) % 2 === 0;
        }
        if (filled) {
          const rect = document.createElementNS(ns, 'rect');
          rect.setAttribute('x', String(x));
          rect.setAttribute('y', String(y));
          rect.setAttribute('width', '1');
          rect.setAttribute('height', '1');
          rect.setAttribute('fill', '#0f172a');
          svg.appendChild(rect);
        }
      }
    }
    return svg;
  }

  function openModal(title, bodyBuilder) {
    const dialog = el('dialog', {
      className: 'lsw-dialog',
      closedby: 'any',
      'aria-labelledby': 'lsw-modal-title'
    });

    const closeBtn = el('button', {
      type: 'button',
      className: 'lsw-btn lsw-btn-sm',
      text: '✕',
      'aria-label': t('close'),
      onClick: () => dialog.close('cancel')
    });

    const header = el('div', { className: 'lsw-dialog-header' }, [
      el('h1', { id: 'lsw-modal-title', text: title }),
      closeBtn
    ]);

    dialog.append(header, bodyBuilder(dialog));

    if (!('closedBy' in HTMLDialogElement.prototype)) {
      let pressedOutside = false;
      const outside = (e) => {
        const r = dialog.getBoundingClientRect();
        return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
      };
      dialog.addEventListener('pointerdown', (e) => { pressedOutside = outside(e); });
      dialog.addEventListener('pointerup', (e) => { if (pressedOutside && outside(e)) dialog.close(); });
    }

    dialog.addEventListener('close', () => {
      dialog.returnValue = '';
      dialog.remove();
    });

    document.body.append(dialog);
    dialog.showModal();
    return dialog;
  }

  function saveCart() {
    localStorage.setItem('lsw_cart', JSON.stringify(state.cart));
  }

  function formatRemaining(isoUtc) {
    if (!isoUtc) return { expired: true, text: t('expiredLabel') };
    const ms = Date.parse(isoUtc.replace(' ', 'T') + 'Z') - Date.now();
    if (Number.isNaN(ms) || ms <= 0) return { expired: true, text: t('expiredLabel') };
    const totalSec = Math.floor(ms / 1000);
    const mins = Math.floor(totalSec / 60);
    const secs = totalSec % 60;
    const mmss = `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
    return {
      expired: false,
      text: t('reservedCountdown').replace('{time}', mmss)
    };
  }

  setInterval(() => {
    document.querySelectorAll('[data-expiry]').forEach((badge) => {
      const rem = formatRemaining(badge.dataset.expiry);
      badge.textContent = rem.expired ? `⚠ ${rem.text}` : `⏳ ${rem.text}`;
      badge.className = `lsw-badge ${rem.expired ? 'lsw-badge-expired' : 'lsw-badge-live'}`;
    });
  }, 1000);

  async function refreshAll() {
    const [events, products, customers, liveOrders, reports] = await Promise.all([
      api('/events'),
      api(`/products${state.selectedEventId ? `?event_id=${state.selectedEventId}` : ''}`),
      api('/customers').catch(() => []),
      api(`/live-orders${state.selectedEventId ? `?event_id=${state.selectedEventId}` : ''}`).catch(() => []),
      api('/reports').catch(() => null)
    ]);

    state.events = events;
    if (!state.selectedEventId && events.length) {
      const active = events.find((e) => e.status === 'live') || events[0];
      state.selectedEventId = Number(active.id);
    }
    state.products = state.selectedEventId
      ? await api(`/products?event_id=${state.selectedEventId}`)
      : products;
    state.offers = state.selectedEventId
      ? await api(`/offers?event_id=${state.selectedEventId}`)
      : [];
    state.customers = customers;
    if (!state.quickCustomerId && customers.length) {
      state.quickCustomerId = Number(customers[0].id);
    }
    state.liveOrders = state.selectedEventId
      ? await api(`/live-orders?event_id=${state.selectedEventId}`).catch(() => liveOrders)
      : liveOrders;
    state.reports = reports;

    if (state.view === 'checkout' && state.checkoutToken) {
      state.checkoutOrder = await api(`/checkout/${encodeURIComponent(state.checkoutToken)}`).catch(() => null);
    }

    if (state.view === 'portal' || state.portalMode) {
      const targetCid = state.portalCustomerId || (customers[0] ? Number(customers[0].id) : 0);
      if (state.portalQuery) {
        state.portalData = await api(`/portal?query=${encodeURIComponent(state.portalQuery)}`).catch(() => null);
      } else if (targetCid > 0) {
        state.portalCustomerId = targetCid;
        state.portalData = await api(`/portal?customer_id=${targetCid}`).catch(() => null);
      }
    }
  }

  function setView(view, extra = {}) {
    state.view = view;
    if (extra.token !== undefined) state.checkoutToken = extra.token;
    const url = new URL(window.location.href);
    url.searchParams.set('view', view);
    if (state.checkoutToken && view === 'checkout') {
      url.searchParams.set('token', state.checkoutToken);
    } else {
      url.searchParams.delete('token');
    }
    window.history.replaceState({}, '', url.toString());
    loadAndRender();
  }

  async function loadAndRender() {
    try {
      await refreshAll();
    } catch (err) {
      showToast(err.message, 'error');
    }
    render();
  }

  function renderTopbar() {
    const cartCount = state.cart.reduce((sum, i) => sum + i.qty, 0);
    const langs = [
      { code: 'es', label: '🇪🇸 ES' },
      { code: 'pt', label: '🇧🇷 PT' },
      { code: 'en', label: '🇺🇸 EN' }
    ].map((item) =>
      el('button', {
        type: 'button',
        className: 'lsw-lang-btn',
        'aria-pressed': state.lang === item.code ? 'true' : 'false',
        text: item.label,
        onClick: () => {
          state.lang = item.code;
          localStorage.setItem('lsw_lang', item.code);
          render();
        }
      })
    );

    if (state.portalMode) {
      const portalTabs = [
        { id: 'bags', label: `👜 ${t('portalTabBags')}` },
        { id: 'store', label: `🛍️ ${t('portalTabStore')}` }
      ];
      return el('header', { className: 'lsw-topbar' }, [
        el('div', { className: 'lsw-topbar-inner' }, [
          el('div', { className: 'lsw-brand' }, [
            el('div', { className: 'lsw-brand-logo', 'aria-hidden': 'true', text: '🛍️' }),
            el('span', { text: `${t('brandTitle')} · ${t('portalTitle')}` })
          ]),
          el('nav', { className: 'lsw-nav', 'aria-label': t('portalTitle') },
            portalTabs.map((item) =>
              el('button', {
                type: 'button',
                className: 'lsw-nav-btn',
                'aria-current': (state.view === 'portal' && state.portalTab === item.id) ? 'page' : null,
                text: item.label,
                onClick: () => {
                  state.portalTab = item.id;
                  state.view = 'portal';
                  render();
                }
              })
            )
          ),
          el('div', { className: 'lsw-topbar-tools' }, [
            el('div', { className: 'lsw-lang-group', role: 'group', 'aria-label': 'Idioma' }, langs),
            el('button', {
              type: 'button',
              className: 'lsw-btn lsw-btn-live lsw-btn-sm',
              text: `🛒 ${t('cartButton')} (${cartCount})`,
              onClick: openCartModal
            })
          ])
        ])
      ]);
    }

    const navItems = [
      { id: 'live', label: `🎥 ${t('navLive')}` },
      { id: 'store', label: `🛍️ ${t('navStore')}` },
      { id: 'checkout', label: `🔗 ${t('navCheckout')}` },
      { id: 'admin', label: `📊 ${t('navAdmin')}` }
    ];

    return el('header', { className: 'lsw-topbar' }, [
      el('div', { className: 'lsw-topbar-inner' }, [
        el('div', { className: 'lsw-brand' }, [
          el('div', { className: 'lsw-brand-logo', 'aria-hidden': 'true', text: '⚡' }),
          el('span', { text: t('brandTitle') }),
          el('span', { className: 'lsw-brand-badge' }, [
            el('span', { className: 'lsw-pulse-dot', 'aria-hidden': 'true' }),
            el('span', { text: t('liveBadge') })
          ])
        ]),
        el('nav', { className: 'lsw-nav', 'aria-label': 'Principal' },
          navItems.map((item) =>
            el('button', {
              type: 'button',
              className: 'lsw-nav-btn',
              'aria-current': state.view === item.id ? 'page' : null,
              text: item.label,
              onClick: () => setView(item.id)
            })
          )
        ),
        el('div', { className: 'lsw-topbar-tools' }, [
          el('a', {
            href: cfg.nonce === 'demo-nonce' ? '/portal' : '?lsw_portal=1',
            target: '_blank',
            rel: 'noopener noreferrer',
            className: 'lsw-btn lsw-btn-sm',
            style: 'background:rgba(255,255,255,0.14);border-color:rgba(255,255,255,0.28);color:#fff;',
            text: `👤 ${t('portalNavBtn')} ↗`
          }),
          el('div', { className: 'lsw-lang-group', role: 'group', 'aria-label': 'Idioma' }, langs),
          el('button', {
            type: 'button',
            className: 'lsw-btn lsw-btn-live lsw-btn-sm',
            text: `🛒 ${t('cartButton')} (${cartCount})`,
            onClick: openCartModal
          })
        ])
      ])
    ]);
  }

  function renderFlowStrip() {
    const currentEvent = state.events.find((e) => Number(e.id) === Number(state.selectedEventId)) || state.events[0];
    const isLiveRunning = state.view === 'live' && currentEvent && currentEvent.status === 'live';
    const isOpen = state.guideOpen !== null ? state.guideOpen : !isLiveRunning;

    const firstTokenOrder = state.liveOrders.find((o) => o.checkout_token);
    const steps = [
      { num: '1', accent: 'live', title: t('step1Title'), desc: t('step1Desc'), action: () => setView('live') },
      { num: '2', accent: 'primary', title: t('step2Title'), desc: t('step2Desc'), action: () => setView('store') },
      {
        num: '3', accent: 'primary', title: t('step3Title'), desc: t('step3Desc'),
        action: () => setView('checkout', firstTokenOrder ? { token: firstTokenOrder.checkout_token } : {})
      },
      { num: '4', accent: 'success', title: t('step4Title'), desc: t('step4Desc'), action: () => setView('admin') }
    ];

    const details = el('details', {
      className: 'lsw-guide-details',
      open: isOpen ? true : null,
      onToggle: (e) => {
        state.guideOpen = e.currentTarget.open;
      }
    }, [
      el('summary', { className: 'lsw-guide-summary', text: t('guideToggleLabel') }),
      el('section', { className: 'lsw-flow-strip', 'aria-label': 'Workflow' },
        steps.map((st) =>
          el('button', { type: 'button', className: 'lsw-flow-step', dataset: { accent: st.accent }, onClick: st.action }, [
            el('div', { className: 'lsw-flow-num', text: st.num }),
            el('div', {}, [
              el('div', { className: 'lsw-flow-title', text: st.title }),
              el('div', { className: 'lsw-flow-desc', text: st.desc })
            ])
          ])
        )
      )
    ]);

    return details;
  }

  // ==================== VIEW 1: STOREFRONT ====================
  function renderStoreView() {
    const filtered = state.products.filter((p) => {
      if (!state.search) return true;
      const q = state.search.toLowerCase();
      return p.name.toLowerCase().includes(q) || (p.sku || '').toLowerCase().includes(q);
    });

    const searchForm = el('search', {}, [
      el('div', { style: 'max-width: 340px; width: 100%;' }, [
        el('input', {
          type: 'search',
          className: 'lsw-input',
          value: state.search,
          placeholder: t('searchPlaceholder'),
          'aria-label': t('searchPlaceholder'),
          onInput: (e) => {
            state.search = e.target.value;
            render();
            const restored = document.querySelector('input[type="search"]');
            if (restored) {
              restored.focus();
              restored.setSelectionRange(state.search.length, state.search.length);
            }
          }
        })
      ])
    ]);

    const cards = filtered.map((prod) => {
      let selectedVarId = prod.variations.length ? prod.variations[0].variation_id : 0;

      const priceEl = el('div', { className: 'lsw-product-price' });
      const stockEl = el('div', { className: 'lsw-btn-row' });
      const barWrap = el('div', { className: 'lsw-stock-bar' });
      const addBtn = el('button', { type: 'button', className: 'lsw-btn lsw-btn-primary', text: t('addToCart') });

      const updateCardState = () => {
        const activeVar = prod.variations.find((v) => v.variation_id === selectedVarId);
        const effPrice = activeVar
          ? (activeVar.offer_price || activeVar.price)
          : (prod.offer_price || prod.price);
        const regPrice = activeVar ? activeVar.price : prod.price;
        const avail = activeVar ? activeVar.available_stock : prod.available_stock;
        const res = activeVar ? activeVar.reserved_quantity : prod.reserved_quantity;
        const phys = Math.max(1, activeVar ? activeVar.stock_quantity : prod.stock_quantity);

        priceEl.replaceChildren();
        if (effPrice < regPrice) {
          priceEl.append(el('span', { className: 'lsw-price-strike', text: money(regPrice) }));
        }
        priceEl.append(document.createTextNode(money(effPrice)));

        stockEl.replaceChildren(
          el('span', {
            className: `lsw-badge ${avail > 0 ? 'lsw-badge-success' : 'lsw-badge-warn'}`,
            text: formatStockLabel(avail, res)
          })
        );

        const availPct = Math.round((avail / phys) * 100);
        const resPct = Math.round((res / phys) * 100);
        barWrap.replaceChildren(
          el('div', { className: 'lsw-stock-bar-avail', style: `width:${availPct}%;` }),
          el('div', { className: 'lsw-stock-bar-res', style: `width:${resPct}%;` })
        );

        addBtn.disabled = avail <= 0;
        addBtn.textContent = avail > 0 ? `🛒 ${t('addToCart')}` : t('outOfStock');
      };

      let varSelect = null;
      if (prod.variations.length) {
        varSelect = el('select', {
          className: 'lsw-select',
          'aria-label': `${prod.name}`,
          onChange: (e) => {
            selectedVarId = Number(e.target.value);
            updateCardState();
          }
        }, prod.variations.map((v) =>
          el('option', {
            value: v.variation_id,
            text: `${v.label} — ${money(v.offer_price || v.price)} (${formatStockLabel(v.available_stock, v.reserved_quantity)})`
          })
        ));
      }

      addBtn.addEventListener('click', () => {
        const activeVar = prod.variations.find((v) => v.variation_id === selectedVarId);
        const effPrice = activeVar ? (activeVar.offer_price || activeVar.price) : (prod.offer_price || prod.price);
        const avail = activeVar ? activeVar.available_stock : prod.available_stock;
        const label = activeVar ? `${prod.name} (${activeVar.label})` : prod.name;

        const existing = state.cart.find((c) => c.product_id === prod.id && c.variation_id === selectedVarId);
        const currentQty = existing ? existing.qty : 0;
        if (currentQty + 1 > avail) {
          showToast(t('outOfStock'), 'error');
          return;
        }
        if (existing) {
          existing.qty += 1;
          existing.unit_price = effPrice;
        } else {
          state.cart.push({
            product_id: prod.id,
            variation_id: selectedVarId,
            name: label,
            qty: 1,
            unit_price: effPrice
          });
        }
        saveCart();
        showToast(`${label} +1`);
        render();
      });

      updateCardState();

      const hasOffer = prod.offer_price || prod.variations.some((v) => v.offer_price);

      return el('article', { className: 'lsw-product-card' }, [
        el('div', { className: 'lsw-product-thumb' }, [
          buildProductSvg(prod.name, 96),
          hasOffer
            ? el('span', { className: 'lsw-badge lsw-badge-live lsw-product-thumb-badge', text: t('flashOfferTag') })
            : null
        ]),
        el('div', { className: 'lsw-product-body' }, [
          el('div', {}, [
            el('strong', { style: 'font-size:1.02rem;', text: prod.name }),
            prod.sku ? el('div', { className: 'lsw-hint', text: `SKU: ${prod.sku}` }) : null
          ]),
          prod.description ? el('p', { className: 'lsw-hint', style: 'margin:0;', text: prod.description }) : null,
          priceEl,
          stockEl,
          barWrap,
          varSelect,
          addBtn
        ])
      ]);
    });

    const confirmationBanner = state.lastStoreOrder
      ? el('div', { className: 'lsw-card', style: 'margin-bottom: 1rem; border-color: var(--lsw-success);' }, [
          el('div', { className: 'lsw-card-header' }, [
            el('strong', { text: `✅ ${state.lastStoreOrder.order_number} — ${t('paidBadge')}` }),
            el('span', { className: 'lsw-badge lsw-badge-success', text: money(state.lastStoreOrder.total) })
          ]),
          state.lastStoreOrder.pix_code
            ? el('div', { className: 'lsw-pix-box' }, [
                buildPixQrSvg(state.lastStoreOrder.pix_code),
                el('div', {}, [
                  el('strong', { text: t('pixCodeLabel') }),
                  el('div', { className: 'lsw-code-box', text: state.lastStoreOrder.pix_code }),
                  el('button', {
                    type: 'button',
                    className: 'lsw-btn lsw-btn-sm',
                    style: 'margin-top:0.5rem;',
                    text: t('pixCopyBtn'),
                    onClick: () => {
                      navigator.clipboard?.writeText(state.lastStoreOrder.pix_code);
                      showToast(`${t('pixCopyBtn')} ✓`);
                    }
                  })
                ])
              ])
            : null
        ])
      : null;

    return el('div', {}, [
      el('div', { className: 'lsw-page-header' }, [
        el('div', {}, [
          el('h1', { text: t('storeTitle') }),
          el('p', { className: 'lsw-subtitle', text: t('storeSubtitle') })
        ]),
        searchForm
      ]),
      confirmationBanner,
      el('div', { className: 'lsw-grid-products' }, cards)
    ]);
  }

  function openCartModal() {
    openModal(`🛒 ${t('cartButton')}`, (dialog) => {
      if (!state.cart.length) {
        return el('div', {}, [
          el('p', { className: 'lsw-subtitle', text: t('emptyCart') }),
          el('button', { type: 'button', className: 'lsw-btn', style: 'margin-top:0.75rem;', text: t('close'), onClick: () => dialog.close() })
        ]);
      }

      const itemsWrap = el('div', { className: 'lsw-order-items-edit' });
      let deliveryMethod = 'delivery';
      let paymentMethod = 'pix';

      const totalEl = el('strong', { style: 'font-size: 1.15rem;' });
      const refreshTotals = () => {
        const sub = state.cart.reduce((s, i) => s + i.qty * i.unit_price, 0);
        const ship = deliveryMethod === 'pickup' ? 0 : 18.9;
        totalEl.textContent = `Total: ${money(sub + ship)}`;
      };

      const renderItems = () => {
        itemsWrap.replaceChildren(
          ...state.cart.map((item, idx) =>
            el('div', { className: 'lsw-order-item-row' }, [
              el('span', { text: `${item.name} (${money(item.unit_price)})` }),
              el('input', {
                type: 'number',
                min: '1',
                className: 'lsw-input lsw-input-sm',
                value: item.qty,
                'aria-label': item.name,
                onChange: (e) => {
                  state.cart[idx].qty = Math.max(1, Number(e.target.value));
                  saveCart();
                  refreshTotals();
                }
              }),
              el('strong', { text: money(item.qty * item.unit_price) }),
              el('button', {
                type: 'button',
                className: 'lsw-btn lsw-btn-danger lsw-btn-sm',
                text: '✕',
                onClick: () => {
                  state.cart.splice(idx, 1);
                  saveCart();
                  if (!state.cart.length) {
                    dialog.close();
                    render();
                  } else {
                    renderItems();
                    refreshTotals();
                  }
                }
              })
            ])
          )
        );
      };
      renderItems();
      refreshTotals();

      const nameInput = el('input', { id: 'cart-name', type: 'text', className: 'lsw-input', required: true, autocomplete: 'name' });
      const phoneInput = el('input', { id: 'cart-phone', type: 'tel', className: 'lsw-input', required: true, autocomplete: 'tel', placeholder: '5511999990000' });
      const emailInput = el('input', { id: 'cart-email', type: 'email', className: 'lsw-input', autocomplete: 'email' });
      const addrInput = el('textarea', { id: 'cart-addr', className: 'lsw-textarea', autocomplete: 'street-address' });

      return el('form', {
        onSubmit: async (e) => {
          e.preventDefault();
          try {
            const order = await api('/store/checkout', {
              method: 'POST',
              body: {
                customer_name: nameInput.value,
                customer_phone: phoneInput.value,
                customer_email: emailInput.value,
                address: addrInput.value,
                delivery_method: deliveryMethod,
                payment_method: paymentMethod,
                items: state.cart
              }
            });
            state.cart = [];
            saveCart();
            state.lastStoreOrder = order;
            dialog.close('ok');
            showToast(`${order.order_number} OK!`);
            await loadAndRender();
          } catch (err) {
            showToast(err.message, 'error');
          }
        }
      }, [
        itemsWrap,
        el('div', { className: 'lsw-field' }, [
          el('label', { for: 'cart-name', text: t('fieldNameReq') }),
          nameInput
        ]),
        el('div', { className: 'lsw-row-2' }, [
          el('div', { className: 'lsw-field' }, [el('label', { for: 'cart-phone', text: 'WhatsApp *' }), phoneInput]),
          el('div', { className: 'lsw-field' }, [el('label', { for: 'cart-email', text: 'E-mail' }), emailInput])
        ]),
        el('div', { className: 'lsw-field' }, [el('label', { for: 'cart-addr', text: t('fieldAddress') }), addrInput]),
        el('fieldset', { className: 'lsw-fieldset' }, [
          el('legend', { text: t('deliveryFieldset') }),
          el('div', { className: 'lsw-radio-grid' }, [
            el('label', { className: 'lsw-radio-card' }, [
              el('input', {
                type: 'radio', name: 'cart_delivery', value: 'delivery', checked: true,
                onChange: () => { deliveryMethod = 'delivery'; refreshTotals(); }
              }),
              el('span', { text: deliveryOptionText() })
            ]),
            el('label', { className: 'lsw-radio-card' }, [
              el('input', {
                type: 'radio', name: 'cart_delivery', value: 'pickup',
                onChange: () => { deliveryMethod = 'pickup'; refreshTotals(); }
              }),
              el('span', { text: pickupOptionText() })
            ])
          ])
        ]),
        el('fieldset', { className: 'lsw-fieldset' }, [
          el('legend', { text: t('paymentFieldset') }),
          el('div', { className: 'lsw-radio-grid' }, [
            el('label', { className: 'lsw-radio-card' }, [
              el('input', { type: 'radio', name: 'cart_payment', value: 'pix', checked: true, onChange: () => { paymentMethod = 'pix'; } }),
              el('span', { text: t('pixOption') })
            ]),
            el('label', { className: 'lsw-radio-card' }, [
              el('input', { type: 'radio', name: 'cart_payment', value: 'card', onChange: () => { paymentMethod = 'card'; } }),
              el('span', { text: t('cardOption') })
            ])
          ])
        ]),
        el('div', { className: 'lsw-btn-row', style: 'justify-content: space-between; margin-top: 1rem;' }, [
          totalEl,
          el('button', { type: 'submit', className: 'lsw-btn lsw-btn-success', text: t('confirmPayBtn') })
        ])
      ]);
    });
  }

  // ==================== VIEW 2: LIVE SALES PANEL ====================
  function buildProductOptionList() {
    const opts = [];
    for (const prod of state.products) {
      if (prod.variations.length) {
        for (const v of prod.variations) {
          const eff = v.offer_price || v.price;
          opts.push({
            value: `${prod.id}:${v.variation_id}`,
            product_id: prod.id,
            variation_id: v.variation_id,
            product_name: prod.name,
            var_label: v.label,
            price: eff,
            avail: v.available_stock,
            reserved: v.reserved_quantity,
            label: `${prod.name} (${v.label}) — ${money(eff)} [${formatStockLabel(v.available_stock, v.reserved_quantity)}]`
          });
        }
      } else {
        const eff = prod.offer_price || prod.price;
        opts.push({
          value: `${prod.id}:0`,
          product_id: prod.id,
          variation_id: 0,
          product_name: prod.name,
          var_label: '',
          price: eff,
          avail: prod.available_stock,
          reserved: prod.reserved_quantity,
          label: `${prod.name} — ${money(eff)} [${formatStockLabel(prod.available_stock, prod.reserved_quantity)}]`
        });
      }
    }
    return opts;
  }

  function openNewEventModal() {
    openModal(t('newLiveBtn'), (dialog) => {
      const titleInput = el('input', { id: 'ev-title', className: 'lsw-input', required: true });
      const channelSelect = el('select', { id: 'ev-chan', className: 'lsw-select' }, [
        el('option', { value: 'Instagram', text: 'Instagram Live' }),
        el('option', { value: 'TikTok', text: 'TikTok Shop / Live' }),
        el('option', { value: 'YouTube', text: 'YouTube Live' }),
        el('option', { value: 'WhatsApp', text: 'WhatsApp VIP' })
      ]);
      const minsInput = el('input', { id: 'ev-mins', type: 'number', min: '1', max: '1440', value: '15', className: 'lsw-input' });

      return el('form', {
        onSubmit: async (e) => {
          e.preventDefault();
          try {
            const ev = await api('/events', {
              method: 'POST',
              body: {
                title: titleInput.value,
                channel: channelSelect.value,
                reservation_minutes: Number(minsInput.value),
                status: 'live'
              }
            });
            state.selectedEventId = Number(ev.id);
            dialog.close();
            showToast(ev.title);
            await loadAndRender();
          } catch (err) {
            showToast(err.message, 'error');
          }
        }
      }, [
        el('div', { className: 'lsw-field' }, [el('label', { for: 'ev-title', text: t('fieldLiveTitleReq') }), titleInput]),
        el('div', { className: 'lsw-row-2' }, [
          el('div', { className: 'lsw-field' }, [el('label', { for: 'ev-chan', text: t('fieldPlatform') }), channelSelect]),
          el('div', { className: 'lsw-field' }, [el('label', { for: 'ev-mins', text: t('fieldHoldMin') }), minsInput])
        ]),
        el('div', { className: 'lsw-btn-row', style: 'justify-content:flex-end;' }, [
          el('button', { type: 'button', className: 'lsw-btn', text: t('cancel'), onClick: () => dialog.close() }),
          el('button', { type: 'submit', className: 'lsw-btn lsw-btn-live', text: t('save') })
        ])
      ]);
    });
  }

  function openOfferModal() {
    const productOpts = buildProductOptionList();
    openModal(t('newOfferBtn'), (dialog) => {
      const prodSel = el('select', { id: 'of-prod', className: 'lsw-select' },
        productOpts.map((o) => el('option', { value: o.value, text: o.label }))
      );
      const priceInput = el('input', {
        id: 'of-price', type: 'number', step: '0.01', min: '0.01', required: true,
        className: 'lsw-input', value: productOpts[0] ? String((productOpts[0].price * 0.85).toFixed(2)) : '49.90'
      });
      const badgeSelect = el('select', { id: 'of-badge', className: 'lsw-select' }, [
        el('option', { value: 'Flash offer', text: t('badgeFlashOffer') }),
        el('option', { value: 'Live price', text: t('badgeLivePrice') })
      ]);

      return el('form', {
        onSubmit: async (e) => {
          e.preventDefault();
          const [pid, vid] = prodSel.value.split(':').map(Number);
          try {
            await api('/offers', {
              method: 'POST',
              body: {
                event_id: state.selectedEventId,
                product_id: pid,
                variation_id: vid,
                offer_price: Number(priceInput.value),
                badge: badgeSelect.value
              }
            });
            dialog.close();
            showToast(t('badgeFlashOffer'));
            await loadAndRender();
          } catch (err) {
            showToast(err.message, 'error');
          }
        }
      }, [
        el('div', { className: 'lsw-field' }, [el('label', { for: 'of-prod', text: t('selectProduct') }), prodSel]),
        el('div', { className: 'lsw-row-2' }, [
          el('div', { className: 'lsw-field' }, [el('label', { for: 'of-price', text: t('unitPriceLabel') }), priceInput]),
          el('div', { className: 'lsw-field' }, [el('label', { for: 'of-badge', text: t('badgeFlashOffer') }), badgeSelect])
        ]),
        el('div', { className: 'lsw-btn-row', style: 'justify-content:flex-end;' }, [
          el('button', { type: 'button', className: 'lsw-btn', text: t('cancel'), onClick: () => dialog.close() }),
          el('button', { type: 'submit', className: 'lsw-btn lsw-btn-primary', text: t('save') })
        ])
      ]);
    });
  }

  function openNewCustomerModal() {
    openModal(t('newCustomerBtn'), (dialog) => {
      const nameIn = el('input', { id: 'cu-name', className: 'lsw-input', required: true });
      const igIn = el('input', { id: 'cu-ig', className: 'lsw-input', placeholder: '@username' });
      const phoneIn = el('input', { id: 'cu-phone', className: 'lsw-input', placeholder: '5511999990000' });
      const emailIn = el('input', { id: 'cu-email', type: 'email', className: 'lsw-input' });
      const addrIn = el('input', { id: 'cu-addr', className: 'lsw-input' });

      return el('form', {
        onSubmit: async (e) => {
          e.preventDefault();
          try {
            const c = await api('/customers', {
              method: 'POST',
              body: {
                name: nameIn.value,
                instagram: igIn.value,
                phone: phoneIn.value,
                email: emailIn.value,
                address: addrIn.value
              }
            });
            state.quickCustomerId = Number(c.id);
            dialog.close();
            showToast(c.name);
            await loadAndRender();
          } catch (err) {
            showToast(err.message, 'error');
          }
        }
      }, [
        el('div', { className: 'lsw-field' }, [el('label', { for: 'cu-name', text: t('fieldNameReq') }), nameIn]),
        el('div', { className: 'lsw-row-2' }, [
          el('div', { className: 'lsw-field' }, [el('label', { for: 'cu-ig', text: 'Instagram (@)' }), igIn]),
          el('div', { className: 'lsw-field' }, [el('label', { for: 'cu-phone', text: 'WhatsApp' }), phoneIn])
        ]),
        el('div', { className: 'lsw-field' }, [el('label', { for: 'cu-email', text: 'E-mail' }), emailIn]),
        el('div', { className: 'lsw-field' }, [el('label', { for: 'cu-addr', text: t('fieldAddress') }), addrIn]),
        el('div', { className: 'lsw-btn-row', style: 'justify-content:flex-end;' }, [
          el('button', { type: 'button', className: 'lsw-btn', text: t('cancel'), onClick: () => dialog.close() }),
          el('button', { type: 'submit', className: 'lsw-btn lsw-btn-primary', text: t('save') })
        ])
      ]);
    });
  }

  function openNewProductModal() {
    openModal(t('newProductBtn'), (dialog) => {
      const nameIn = el('input', { id: 'pr-name', className: 'lsw-input', required: true });
      const skuIn = el('input', { id: 'pr-sku', className: 'lsw-input' });
      const priceIn = el('input', { id: 'pr-price', type: 'number', step: '0.01', min: '0.01', required: true, className: 'lsw-input', value: '149.90' });
      const stockIn = el('input', { id: 'pr-stock', type: 'number', min: '0', required: true, className: 'lsw-input', value: '15' });
      const varsIn = el('input', { id: 'pr-vars', className: 'lsw-input', placeholder: 'P, M, G' });

      return el('form', {
        onSubmit: async (e) => {
          e.preventDefault();
          const varLabels = varsIn.value.split(',').map((s) => s.trim()).filter(Boolean);
          const variations = varLabels.map((lbl) => ({
            label: lbl,
            price: Number(priceIn.value),
            stock_quantity: Number(stockIn.value)
          }));
          try {
            await api('/products', {
              method: 'POST',
              body: {
                name: nameIn.value,
                sku: skuIn.value,
                price: Number(priceIn.value),
                stock_quantity: Number(stockIn.value),
                variations
              }
            });
            dialog.close();
            showToast(nameIn.value);
            await loadAndRender();
          } catch (err) {
            showToast(err.message, 'error');
          }
        }
      }, [
        el('div', { className: 'lsw-field' }, [el('label', { for: 'pr-name', text: t('fieldProdNameReq') }), nameIn]),
        el('div', { className: 'lsw-row-2' }, [
          el('div', { className: 'lsw-field' }, [el('label', { for: 'pr-sku', text: 'SKU' }), skuIn]),
          el('div', { className: 'lsw-field' }, [el('label', { for: 'pr-price', text: t('unitPriceLabel') }), priceIn])
        ]),
        el('div', { className: 'lsw-row-2' }, [
          el('div', { className: 'lsw-field' }, [el('label', { for: 'pr-stock', text: t('qtyLabel') }), stockIn]),
          el('div', { className: 'lsw-field' }, [el('label', { for: 'pr-vars', text: t('fieldVars') }), varsIn])
        ]),
        el('div', { className: 'lsw-btn-row', style: 'justify-content:flex-end;' }, [
          el('button', { type: 'button', className: 'lsw-btn', text: t('cancel'), onClick: () => dialog.close() }),
          el('button', { type: 'submit', className: 'lsw-btn lsw-btn-primary', text: t('save') })
        ])
      ]);
    });
  }

  function renderStreamSimulator(currentEvent, productOpts) {
    const featured = state.products[0];
    const sampleChats = [];
    if (state.customers[0] && productOpts[0]) {
      sampleChats.push({
        customer: state.customers[0],
        opt: productOpts[0],
        msg: t('chatWantItem').replace('{item}', productOpts[0].product_name)
      });
    }
    if (state.customers[1] && productOpts[Math.min(2, productOpts.length - 1)]) {
      const o = productOpts[Math.min(2, productOpts.length - 1)];
      sampleChats.push({
        customer: state.customers[1],
        opt: o,
        msg: t('chatHoldItem').replace('{item}', o.product_name)
      });
    }
    if (state.customers[2] && productOpts[productOpts.length - 1]) {
      const o = productOpts[productOpts.length - 1];
      sampleChats.push({
        customer: state.customers[2],
        opt: o,
        msg: t('chatTakeItem').replace('{item}', o.product_name)
      });
    }

    return el('section', { className: 'lsw-stream-card', 'aria-label': t('streamLiveNow') }, [
      el('div', { className: 'lsw-stream-top' }, [
        el('span', { className: 'lsw-stream-pill' }, [
          el('span', { className: 'lsw-pulse-dot', 'aria-hidden': 'true' }),
          el('span', { text: `${t('streamLiveNow')} · ${currentEvent ? currentEvent.channel : 'Instagram'}` })
        ]),
        el('span', { className: 'lsw-stream-viewers', text: `👁️ ${t('streamViewers')}` })
      ]),
      featured
        ? el('div', { className: 'lsw-stream-spotlight' }, [
            buildProductSvg(featured.name, 52),
            el('div', {}, [
              el('div', { style: 'font-size:0.74rem;color:#fbcfe8;font-weight:700;', text: t('streamFeatured') }),
              el('strong', { text: featured.name }),
              el('div', {
                style: 'font-size:0.86rem;color:#e0e7ff;',
                text: `${money(featured.offer_price || featured.price)} · ${formatStockLabel(featured.available_stock, featured.reserved_quantity)}`
              })
            ])
          ])
        : null,
      el('div', { style: 'font-size:0.78rem;color:#cbd5e1;font-weight:700;margin-bottom:0.4rem;', text: t('streamChatTitle') }),
      el('div', { className: 'lsw-stream-chat' }, sampleChats.map((ch) =>
        el('div', { className: 'lsw-chat-bubble' }, [
          el('span', { className: 'lsw-chat-text' }, [
            el('strong', { text: `${ch.customer.instagram || ch.customer.name}: ` }),
            document.createTextNode(ch.msg)
          ]),
          el('button', {
            type: 'button',
            className: 'lsw-chat-btn',
            text: t('streamAddOneClick'),
            onClick: async () => {
              try {
                await api('/live-orders', {
                  method: 'POST',
                  body: {
                    event_id: currentEvent ? Number(currentEvent.id) : 0,
                    customer_id: Number(ch.customer.id),
                    accumulate: true,
                    notes: ch.msg,
                    items: [{
                      product_id: ch.opt.product_id,
                      variation_id: ch.opt.variation_id,
                      qty: 1,
                      unit_price: ch.opt.price
                    }]
                  }
                });
                showToast(`+1 ${ch.opt.product_name} → ${ch.customer.name}`);
                await loadAndRender();
              } catch (err) {
                showToast(err.message, 'error');
              }
            }
          })
        ])
      ))
    ]);
  }

  function buildOrderStatusBadge(order) {
    if (order.status === 'processing' || order.status === 'completed') {
      return el('span', { className: 'lsw-badge lsw-badge-success', text: `✅ ${t('paid')}` });
    }
    if (order.status === 'cancelled') {
      return el('span', { className: 'lsw-badge lsw-badge-muted', text: t('cancelled') });
    }
    const rem = formatRemaining(order.reservation_expiry);
    if (rem.expired) {
      return el('span', { className: 'lsw-badge lsw-badge-expired', text: `⚠ ${t('expiredStatus')}` });
    }
    return el('span', { className: 'lsw-badge lsw-badge-warn', text: `⏳ ${t('pending')}` });
  }

  function renderActiveOrdersSection() {
    // Sort: active/awaiting Pix first, then expired, then paid, then cancelled
    const priority = (o) => {
      if (o.status === 'processing' || o.status === 'completed') return 2;
      if (o.status === 'cancelled') return 3;
      const rem = formatRemaining(o.reservation_expiry);
      return rem.expired ? 1 : 0;
    };
    const sortedOrders = [...state.liveOrders].sort((a, b) => priority(a) - priority(b));

    const orderCards = sortedOrders.length
      ? sortedOrders.map((order) => {
          const isOpen = order.status === 'pending' || order.status === 'on-hold';
          const rem = formatRemaining(order.reservation_expiry);
          const draftItems = order.items.map((it) => Object.assign({}, it));

          const itemsContainer = el('div', { className: 'lsw-order-items-edit' });
          const renderDraftItems = () => {
            itemsContainer.replaceChildren(
              ...draftItems.map((it, idx) =>
                el('div', { className: 'lsw-order-item-row' }, [
                  el('strong', { text: it.name }),
                  el('input', {
                    type: 'number',
                    min: '1',
                    className: 'lsw-input lsw-input-sm',
                    value: it.qty,
                    disabled: !isOpen,
                    'aria-label': it.name,
                    onChange: (e) => { draftItems[idx].qty = Math.max(1, Number(e.target.value)); }
                  }),
                  el('input', {
                    type: 'number',
                    step: '0.01',
                    min: '0',
                    className: 'lsw-input lsw-input-sm',
                    value: Number(it.unit_price).toFixed(2),
                    disabled: !isOpen,
                    'aria-label': it.name,
                    onChange: (e) => { draftItems[idx].unit_price = Math.max(0, Number(e.target.value)); }
                  }),
                  isOpen
                    ? el('button', {
                        type: 'button',
                        className: 'lsw-btn lsw-btn-danger lsw-btn-sm',
                        text: '✕',
                        onClick: () => {
                          if (draftItems.length <= 1) return;
                          draftItems.splice(idx, 1);
                          renderDraftItems();
                        }
                      })
                    : el('span', { className: 'lsw-badge lsw-badge-success', text: money(it.line_total) })
                ])
              )
            );
          };
          renderDraftItems();

          const fullCheckoutUrl = new URL(order.checkout_url || `?view=checkout&token=${order.checkout_token}`, window.location.href).href;
          const waText = encodeURIComponent(
            `Olá ${order.customer_name}! ${order.order_number} (${money(order.total)}): ${fullCheckoutUrl}`
          );
          const cleanPhone = (order.customer_phone || '').replace(/\D/g, '');
          const waUrl = `https://wa.me/${cleanPhone}?text=${waText}`;

          return el('article', { className: 'lsw-live-order-card' }, [
            el('div', { className: 'lsw-live-order-top' }, [
              el('div', {}, [
                el('div', { className: 'lsw-btn-row' }, [
                  el('strong', { style: 'font-size:1.03rem;', text: `${order.order_number} · ${order.customer_name}` }),
                  order.customer_instagram ? el('span', { className: 'lsw-badge lsw-badge-primary', text: order.customer_instagram }) : null,
                  buildOrderStatusBadge(order)
                ]),
                el('div', { className: 'lsw-hint', text: `WhatsApp: ${order.customer_phone || '—'} · Total: ${money(order.total)}` })
              ]),
              el('div', { className: 'lsw-order-inline-actions' }, [
                isOpen
                  ? el('span', {
                      className: `lsw-badge ${rem.expired ? 'lsw-badge-expired' : 'lsw-badge-live'}`,
                      dataset: { expiry: order.reservation_expiry || '' },
                      text: rem.expired ? `⚠ ${rem.text}` : `⏳ ${rem.text}`
                    })
                  : null,
                el('button', {
                  type: 'button',
                  className: 'lsw-btn lsw-btn-primary lsw-btn-sm',
                  text: `🔗 ${t('copyLink')}`,
                  onClick: () => {
                    navigator.clipboard?.writeText(fullCheckoutUrl);
                    showToast(`${t('copyLink')} ✓`);
                  }
                })
              ])
            ]),
            itemsContainer,
            el('div', { className: 'lsw-btn-row' }, [
              isOpen
                ? el('button', {
                    type: 'button',
                    className: 'lsw-btn lsw-btn-sm',
                    text: t('saveItems'),
                    onClick: async () => {
                      try {
                        await api(`/live-orders/${order.id}`, { method: 'PATCH', body: { items: draftItems } });
                        showToast(`${order.order_number} ✓`);
                        await loadAndRender();
                      } catch (err) {
                        showToast(err.message, 'error');
                      }
                    }
                  })
                : null,
              isOpen
                ? el('button', {
                    type: 'button',
                    className: 'lsw-btn lsw-btn-sm',
                    text: t('extend15'),
                    onClick: async () => {
                      await api(`/live-orders/${order.id}`, { method: 'PATCH', body: { extend_minutes: 15 } });
                      showToast('+15 min ✓');
                      await loadAndRender();
                    }
                  })
                : null,
              el('button', {
                type: 'button',
                className: 'lsw-btn lsw-btn-success lsw-btn-sm',
                text: t('openCheckout'),
                onClick: () => setView('checkout', { token: order.checkout_token })
              }),
              el('a', {
                href: waUrl,
                target: '_blank',
                rel: 'noopener noreferrer',
                className: 'lsw-btn lsw-btn-whatsapp lsw-btn-sm',
                text: `💬 ${t('sendWhatsapp')}`
              }),
              el('button', {
                type: 'button',
                className: 'lsw-btn lsw-btn-sm',
                text: `📩 ${t('copyDirect')}`,
                onClick: () => {
                  const directText = `${order.customer_name} — ${order.order_number} (${money(order.total)}): ${fullCheckoutUrl}`;
                  navigator.clipboard?.writeText(directText);
                  showToast('DM ✓');
                }
              }),
              isOpen
                ? el('button', {
                    type: 'button',
                    className: 'lsw-btn lsw-btn-danger lsw-btn-sm',
                    text: t('cancelOrder'),
                    onClick: async () => {
                      await api(`/live-orders/${order.id}`, { method: 'DELETE' });
                      showToast(`${order.order_number} ${t('cancelled')}`);
                      await loadAndRender();
                    }
                  })
                : null
            ])
          ]);
        })
      : [el('p', { className: 'lsw-subtitle', text: t('noLiveOrders') })];

    return el('section', { className: 'lsw-card lsw-active-orders-panel' }, [
      el('div', { className: 'lsw-card-header' }, [
        el('h2', { className: 'lsw-card-title', text: `⚡ ${t('openBagsTitle')} (${state.liveOrders.length})` })
      ]),
      el('div', { className: 'lsw-order-list' }, orderCards)
    ]);
  }

  function renderLiveView() {
    const currentEvent = state.events.find((e) => Number(e.id) === Number(state.selectedEventId)) || state.events[0];
    const productOpts = buildProductOptionList();
    if (!state.quickProductKey && productOpts.length) {
      state.quickProductKey = productOpts[0].value;
    }

    const eventSelect = el('select', {
      id: 'lsw-live-event',
      className: 'lsw-select',
      onChange: (e) => {
        state.selectedEventId = Number(e.target.value);
        loadAndRender();
      }
    }, state.events.map((ev) =>
      el('option', {
        value: ev.id,
        selected: currentEvent && Number(ev.id) === Number(currentEvent.id),
        text: `${ev.title} (${ev.channel}) — ${ev.status === 'live' ? '🔴 ' + t('liveBadge') : ev.status}`
      })
    ));

    const custSelect = el('select', {
      id: 'lsw-live-cust',
      className: 'lsw-select',
      required: true,
      onChange: (e) => { state.quickCustomerId = Number(e.target.value); }
    }, state.customers.map((c) =>
      el('option', {
        value: c.id,
        selected: Number(c.id) === Number(state.quickCustomerId),
        text: `${c.name}${c.instagram ? ' (' + c.instagram + ')' : ''} — ${c.phone || '—'}`
      })
    ));

    const chosenOpt = productOpts.find((o) => o.value === state.quickProductKey) || productOpts[0];

    const priceInput = el('input', {
      id: 'lsw-live-price',
      type: 'number',
      step: '0.01',
      min: '0.01',
      required: true,
      className: 'lsw-input',
      value: chosenOpt ? String(chosenOpt.price.toFixed(2)) : '0.00'
    });

    const prodSelect = el('select', {
      id: 'lsw-live-prod',
      className: 'lsw-select',
      onChange: () => {
        state.quickProductKey = prodSelect.value;
        const chosen = productOpts.find((o) => o.value === prodSelect.value);
        if (chosen) priceInput.value = chosen.price.toFixed(2);
      }
    }, productOpts.map((o) =>
      el('option', { value: o.value, selected: o.value === state.quickProductKey, text: o.label })
    ));

    const customerChips = el('div', { className: 'lsw-chip-row' }, state.customers.slice(0, 6).map((c) =>
      el('button', {
        type: 'button',
        className: 'lsw-chip',
        'aria-pressed': Number(c.id) === Number(state.quickCustomerId) ? 'true' : 'false',
        text: `👤 ${c.instagram || c.name}`,
        onClick: () => {
          state.quickCustomerId = Number(c.id);
          custSelect.value = String(c.id);
          render();
        }
      })
    ));

    const miniProds = el('div', { className: 'lsw-mini-prod-grid' }, productOpts.slice(0, 4).map((o) =>
      el('button', {
        type: 'button',
        className: 'lsw-mini-prod',
        'aria-pressed': o.value === state.quickProductKey ? 'true' : 'false',
        onClick: () => {
          state.quickProductKey = o.value;
          prodSelect.value = o.value;
          priceInput.value = o.price.toFixed(2);
          render();
        }
      }, [
        buildProductSvg(o.product_name, 36),
        el('div', { style: 'min-width:0;' }, [
          el('div', { style: 'font-weight:700;font-size:0.8rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;', text: o.product_name }),
          el('div', {
            className: 'lsw-hint',
            style: 'font-size:0.72rem;',
            text: `${o.var_label ? o.var_label + ' · ' : ''}${money(o.price)} · ${formatStockLabel(o.avail, o.reserved)}`
          })
        ])
      ])
    ));

    const qtyInput = el('input', { id: 'lsw-live-qty', type: 'number', min: '1', required: true, className: 'lsw-input', value: '1' });
    const notesInput = el('input', { id: 'lsw-live-notes', type: 'text', className: 'lsw-input' });
    const accCheck = el('input', { id: 'lsw-live-acc', type: 'checkbox', checked: true, style: 'width:18px;height:18px;accent-color:var(--lsw-primary);' });

    const manualForm = el('form', {
      className: 'lsw-card',
      onSubmit: async (e) => {
        e.preventDefault();
        if (!prodSelect.value || !custSelect.value) return;
        const [pid, vid] = prodSelect.value.split(':').map(Number);
        try {
          await api('/live-orders', {
            method: 'POST',
            body: {
              event_id: currentEvent ? Number(currentEvent.id) : 0,
              customer_id: Number(custSelect.value),
              accumulate: accCheck.checked,
              notes: notesInput.value,
              items: [{
                product_id: pid,
                variation_id: vid,
                qty: Number(qtyInput.value),
                unit_price: Number(priceInput.value)
              }]
            }
          });
          showToast('✓');
          await loadAndRender();
        } catch (err) {
          showToast(err.message, 'error');
        }
      }
    }, [
      el('div', { className: 'lsw-card-header' }, [
        el('h2', { className: 'lsw-card-title', text: t('manualOrderTitle') })
      ]),
      el('div', { className: 'lsw-field' }, [el('label', { for: 'lsw-live-event', text: t('selectEvent') }), eventSelect]),
      el('div', { className: 'lsw-field' }, [
        el('label', { text: t('quickCustomerLabel') }),
        customerChips,
        custSelect
      ]),
      el('div', { className: 'lsw-field' }, [
        el('label', { for: 'lsw-live-prod', text: t('quickProductLabel') }),
        miniProds,
        prodSelect
      ]),
      el('div', { className: 'lsw-row-2' }, [
        el('div', { className: 'lsw-field' }, [el('label', { for: 'lsw-live-price', text: t('unitPriceLabel') }), priceInput]),
        el('div', { className: 'lsw-field' }, [el('label', { for: 'lsw-live-qty', text: t('qtyLabel') }), qtyInput])
      ]),
      el('div', { className: 'lsw-field' }, [el('label', { for: 'lsw-live-notes', text: t('notesLabel') }), notesInput]),
      el('label', { style: 'display:flex;align-items:center;gap:0.5rem;margin-bottom:1rem;cursor:pointer;font-size:0.88rem;' }, [
        accCheck,
        el('span', { text: t('accumulateCheck') })
      ]),
      el('button', { type: 'submit', className: 'lsw-btn lsw-btn-live', style: 'width:100%;', text: t('submitLiveOrder') })
    ]);

    const offersBar = state.offers.length
      ? el('div', { className: 'lsw-card', style: 'margin-bottom:1rem;' }, [
          el('div', { className: 'lsw-btn-row' }, [
            el('strong', { text: t('activeOffersLabel') }),
            ...state.offers.map((of) => {
              const p = state.products.find((pr) => Number(pr.id) === Number(of.product_id));
              const label = p ? p.name : `#${of.product_id}`;
              return el('span', {
                className: 'lsw-badge lsw-badge-live',
                text: `${translateOfferBadge(of.badge)}: ${label} — ${money(of.offer_price)}`
              });
            })
          ])
        ])
      : null;

    return el('div', {}, [
      el('div', { className: 'lsw-page-header' }, [
        el('div', {}, [
          el('h1', { text: t('liveTitle') }),
          el('p', { className: 'lsw-subtitle', text: t('liveSubtitle') })
        ]),
        el('div', { className: 'lsw-btn-row' }, [
          el('button', { type: 'button', className: 'lsw-btn lsw-btn-live', text: t('newLiveBtn'), onClick: openNewEventModal }),
          el('button', { type: 'button', className: 'lsw-btn', text: t('newOfferBtn'), onClick: openOfferModal }),
          el('button', { type: 'button', className: 'lsw-btn', text: t('newCustomerBtn'), onClick: openNewCustomerModal })
        ])
      ]),
      offersBar,
      // Active orders prioritized at the top during live!
      renderActiveOrdersSection(),
      el('div', { className: 'lsw-live-layout' }, [
        renderStreamSimulator(currentEvent, productOpts),
        manualForm
      ])
    ]);
  }

  // ==================== VIEW 3: PERSONALIZED CHECKOUT LINK ====================
  function renderCheckoutView() {
    let order = state.checkoutOrder;
    const openCandidates = state.liveOrders.filter((o) => o.checkout_token);

    if (!order && openCandidates.length && !state.checkoutToken) {
      const firstOpen = openCandidates.find((o) => o.status === 'pending') || openCandidates[0];
      if (firstOpen) {
        state.checkoutToken = firstOpen.checkout_token;
        order = firstOpen;
      }
    }

    const tokenSelector = openCandidates.length
      ? el('div', { className: 'lsw-card', style: 'margin-bottom: 1rem;' }, [
          el('div', { className: 'lsw-field', style: 'margin:0;' }, [
            el('label', { for: 'chk-pick', text: t('openCheckout') }),
            el('select', {
              id: 'chk-pick',
              className: 'lsw-select',
              onChange: (e) => setView('checkout', { token: e.target.value })
            }, [
              ...openCandidates.map((o) =>
                el('option', {
                  value: o.checkout_token,
                  selected: o.checkout_token === state.checkoutToken,
                  text: `${o.order_number} · ${o.customer_name} (${money(o.total)}) — ${o.status}`
                })
              )
            ])
          ])
        ])
      : null;

    if (!order) {
      return el('div', {}, [
        el('div', { className: 'lsw-page-header' }, [
          el('div', {}, [
            el('h1', { text: t('checkoutTitle') }),
            el('p', { className: 'lsw-subtitle', text: t('checkoutSubtitle') })
          ])
        ]),
        el('div', { className: 'lsw-card' }, [
          el('p', { text: t('noLiveOrders') })
        ])
      ]);
    }

    const isPaid = order.status === 'processing' || order.status === 'completed';
    let deliveryMethod = order.delivery_method || 'delivery';
    let paymentMethod = order.payment_method || 'pix';

    const shippingPreview = el('span');
    const totalPreview = el('strong', { style: 'font-size: 1.3rem;' });
    const cardFields = el('div', { style: 'display:none; margin-top: 0.75rem;' }, [
      el('div', { className: 'lsw-field' }, [
        el('label', { for: 'cc-num', text: t('fieldCardNum') }),
        el('input', { id: 'cc-num', type: 'text', autocomplete: 'cc-number', inputmode: 'numeric', className: 'lsw-input', value: '4532 •••• •••• 8910' })
      ]),
      el('div', { className: 'lsw-row-2' }, [
        el('div', { className: 'lsw-field' }, [
          el('label', { for: 'cc-exp', text: t('fieldCardExp') }),
          el('input', { id: 'cc-exp', type: 'text', autocomplete: 'cc-exp', className: 'lsw-input', value: '09/29' })
        ]),
        el('div', { className: 'lsw-field' }, [
          el('label', { for: 'cc-csc', text: 'CVV' }),
          el('input', { id: 'cc-csc', type: 'text', autocomplete: 'cc-csc', inputmode: 'numeric', className: 'lsw-input', value: '123' })
        ])
      ])
    ]);

    const updateTotals = () => {
      const ship = deliveryMethod === 'pickup' ? 0 : 18.9;
      shippingPreview.textContent = ship === 0 ? pickupOptionText() : money(ship);
      totalPreview.textContent = money(Number(order.subtotal) + ship);
      cardFields.style.display = paymentMethod === 'card' ? 'block' : 'none';
    };
    updateTotals();

    const nameIn = el('input', { id: 'chk-name', className: 'lsw-input', required: true, value: order.customer_name || '' });
    const phoneIn = el('input', { id: 'chk-phone', className: 'lsw-input', required: true, value: order.customer_phone || '' });
    const addrIn = el('textarea', { id: 'chk-addr', className: 'lsw-textarea' });
    addrIn.value = order.address || '';

    const rem = formatRemaining(order.reservation_expiry);

    const checkoutCard = el('div', { className: 'lsw-card', style: 'max-width: 780px;' }, [
      el('div', { className: 'lsw-card-header' }, [
        el('div', {}, [
          el('h2', { className: 'lsw-card-title', text: `✨ ${order.order_number} · ${order.customer_name}` }),
          order.customer_instagram ? el('span', { className: 'lsw-badge lsw-badge-primary', text: order.customer_instagram }) : null
        ]),
        isPaid
          ? el('span', { className: 'lsw-badge lsw-badge-success', text: `✅ ${t('paidBadge')}` })
          : el('span', {
              className: `lsw-badge ${rem.expired ? 'lsw-badge-expired' : 'lsw-badge-live'}`,
              dataset: { expiry: order.reservation_expiry || '' },
              text: rem.expired ? `⚠ ${rem.text}` : `⏳ ${rem.text}`
            })
      ]),
      el('div', { className: 'lsw-order-items-edit' }, order.items.map((it) =>
        el('div', { className: 'lsw-order-item-row', style: 'grid-template-columns: auto minmax(0, 1fr) auto auto;' }, [
          buildProductSvg(it.name, 36),
          el('strong', { text: `${it.qty}x ${it.name}` }),
          el('span', { className: 'lsw-hint', text: `${money(it.unit_price)}/un` }),
          el('strong', { text: money(it.line_total) })
        ])
      )),
      el('div', { style: 'display:flex;justify-content:space-between;padding:0.5rem 0;border-top:1px solid var(--lsw-border);' }, [
        el('span', { text: 'Subtotal' }),
        el('strong', { text: money(order.subtotal) })
      ]),
      el('div', { style: 'display:flex;justify-content:space-between;padding:0.35rem 0;' }, [
        el('span', { text: t('deliveryFieldset') }),
        shippingPreview
      ]),
      el('div', { style: 'display:flex;justify-content:space-between;padding:0.5rem 0 1rem;border-bottom:1px solid var(--lsw-border);margin-bottom:1rem;' }, [
        el('strong', { text: 'Total' }),
        totalPreview
      ]),
      isPaid
        ? el('div', {}, [
            el('p', { className: 'lsw-badge lsw-badge-success', text: `${t('paidBadge')} (${(order.payment_method || 'pix').toUpperCase()})` }),
            order.pix_code
              ? el('div', { className: 'lsw-pix-box' }, [
                  buildPixQrSvg(order.pix_code),
                  el('div', {}, [
                    el('strong', { text: t('pixCodeLabel') }),
                    el('div', { className: 'lsw-code-box', text: order.pix_code })
                  ])
                ])
              : null
          ])
        : el('form', {
            onSubmit: async (e) => {
              e.preventDefault();
              try {
                const res = await api(`/checkout/${encodeURIComponent(order.checkout_token)}/pay`, {
                  method: 'POST',
                  body: {
                    customer_name: nameIn.value,
                    customer_phone: phoneIn.value,
                    address: addrIn.value,
                    delivery_method: deliveryMethod,
                    payment_method: paymentMethod,
                    confirm_payment: true
                  }
                });
                state.checkoutOrder = res.order;
                showToast(`${t('paidBadge')} ✓`);
                await loadAndRender();
              } catch (err) {
                showToast(err.message, 'error');
              }
            }
          }, [
            el('div', { className: 'lsw-row-2' }, [
              el('div', { className: 'lsw-field' }, [el('label', { for: 'chk-name', text: t('fieldNameReq') }), nameIn]),
              el('div', { className: 'lsw-field' }, [el('label', { for: 'chk-phone', text: 'WhatsApp *' }), phoneIn])
            ]),
            el('div', { className: 'lsw-field' }, [el('label', { for: 'chk-addr', text: t('fieldAddress') }), addrIn]),
            el('fieldset', { className: 'lsw-fieldset' }, [
              el('legend', { text: t('deliveryFieldset') }),
              el('div', { className: 'lsw-radio-grid' }, [
                el('label', { className: 'lsw-radio-card' }, [
                  el('input', {
                    type: 'radio', name: 'chk_delivery', value: 'delivery', checked: deliveryMethod === 'delivery',
                    onChange: () => { deliveryMethod = 'delivery'; updateTotals(); }
                  }),
                  el('span', { text: `🚚 ${deliveryOptionText()}` })
                ]),
                el('label', { className: 'lsw-radio-card' }, [
                  el('input', {
                    type: 'radio', name: 'chk_delivery', value: 'pickup', checked: deliveryMethod === 'pickup',
                    onChange: () => { deliveryMethod = 'pickup'; updateTotals(); }
                  }),
                  el('span', { text: `🏬 ${pickupOptionText()}` })
                ])
              ])
            ]),
            el('fieldset', { className: 'lsw-fieldset' }, [
              el('legend', { text: t('paymentFieldset') }),
              el('div', { className: 'lsw-radio-grid' }, [
                el('label', { className: 'lsw-radio-card' }, [
                  el('input', {
                    type: 'radio', name: 'chk_payment', value: 'pix', checked: paymentMethod === 'pix',
                    onChange: () => { paymentMethod = 'pix'; updateTotals(); }
                  }),
                  el('span', { text: `💠 ${t('pixOption')}` })
                ]),
                el('label', { className: 'lsw-radio-card' }, [
                  el('input', {
                    type: 'radio', name: 'chk_payment', value: 'card', checked: paymentMethod === 'card',
                    onChange: () => { paymentMethod = 'card'; updateTotals(); }
                  }),
                  el('span', { text: `💳 ${t('cardOption')}` })
                ])
              ]),
              cardFields
            ]),
            el('button', { type: 'submit', className: 'lsw-btn lsw-btn-success', style: 'width:100%;', text: `✅ ${t('confirmPayBtn')}` })
          ])
    ]);

    return el('div', {}, [
      el('div', { className: 'lsw-page-header' }, [
        el('div', {}, [
          el('h1', { text: t('checkoutTitle') }),
          el('p', { className: 'lsw-subtitle', text: t('checkoutSubtitle') })
        ])
      ]),
      tokenSelector,
      checkoutCard
    ]);
  }

  // ==================== VIEW 4: ADMIN & REPORTS ====================
  function renderResponsiveTable(captionText, columns, rows) {
    const tableId = 'tbl-' + Math.random().toString(36).slice(2, 8);
    return el('div', {
      className: 'lsw-table-wrapper',
      tabindex: '0',
      role: 'region',
      'aria-labelledby': tableId
    }, [
      el('table', { className: 'lsw-table' }, [
        el('caption', { id: tableId, text: captionText }),
        el('thead', {}, [
          el('tr', {}, columns.map((c) => el('th', { scope: 'col', text: c })))
        ]),
        el('tbody', {}, rows.map((row) =>
          el('tr', {}, row.map((cell, idx) =>
            idx === 0
              ? el('th', { scope: 'row' }, [cell])
              : el('td', { dataset: { label: columns[idx] } }, [cell])
          ))
        ))
      ])
    ]);
  }

  function renderAdminView() {
    const rep = state.reports || { summary: {}, top_products: [], top_customers: [], recent_orders: [] };
    const s = rep.summary || {};

    const kpis = el('div', { className: 'lsw-kpi-grid' }, [
      el('div', { className: 'lsw-kpi-card' }, [
        el('div', { className: 'lsw-kpi-label', text: `💰 ${t('kpiRevenue')}` }),
        el('div', { className: 'lsw-kpi-value', text: money(s.total_revenue) }),
        el('div', { className: 'lsw-kpi-sub', text: `${s.paid_orders || 0} ${t('paid')}` })
      ]),
      el('div', { className: 'lsw-kpi-card' }, [
        el('div', { className: 'lsw-kpi-label', text: `🎥 ${t('kpiLiveVsStore')}` }),
        el('div', { className: 'lsw-kpi-value', text: money(s.live_revenue) }),
        el('div', { className: 'lsw-kpi-sub', text: `${t('webLabel')}: ${money(s.store_revenue)}` })
      ]),
      el('div', { className: 'lsw-kpi-card' }, [
        el('div', { className: 'lsw-kpi-label', text: `💠 ${t('kpiPixVsCard')}` }),
        el('div', { className: 'lsw-kpi-value', text: money(s.pix_revenue) }),
        el('div', { className: 'lsw-kpi-sub', text: `${t('cardLabel')}: ${money(s.card_revenue)}` })
      ]),
      el('div', { className: 'lsw-kpi-card' }, [
        el('div', { className: 'lsw-kpi-label', text: `⏳ ${t('kpiOpenLives')}` }),
        el('div', { className: 'lsw-kpi-value', text: String(s.pending_live_orders || 0) }),
        el('div', { className: 'lsw-kpi-sub', text: `${s.active_reservations || 0} ${t('reservedInLives')}` })
      ])
    ]);

    const tabs = [
      { id: 'orders', label: t('tabOrders') },
      { id: 'products', label: t('tabProducts') },
      { id: 'customers', label: t('tabCustomers') },
      { id: 'reports', label: t('tabReports') }
    ];

    const tabBar = el('div', { className: 'lsw-btn-row', style: 'margin-bottom: 1rem;' }, tabs.map((tb) =>
      el('button', {
        type: 'button',
        className: `lsw-btn ${state.adminTab === tb.id ? 'lsw-btn-primary' : ''}`,
        text: tb.label,
        onClick: () => { state.adminTab = tb.id; render(); }
      })
    ));

    let tabBody = null;
    if (state.adminTab === 'orders') {
      tabBody = renderResponsiveTable(
        t('tabOrders'),
        ['#', t('colSource'), t('colCustomer'), t('colDelivery'), t('colPayment'), t('colStatus'), t('colTotal')],
        (rep.recent_orders || []).map((o) => [
          el('strong', { text: o.order_number }),
          el('span', { className: `lsw-badge ${o.source === 'live' ? 'lsw-badge-live' : 'lsw-badge-primary'}`, text: o.source === 'live' ? t('sourceLive') : t('sourceWeb') }),
          `${o.customer_name}${o.customer_instagram ? ' (' + o.customer_instagram + ')' : ''}`,
          o.delivery_method === 'pickup' ? t('pickupShort') : t('deliveryShort'),
          (o.payment_method || '—').toUpperCase(),
          buildOrderStatusBadge(o),
          el('strong', { text: money(o.total) })
        ])
      );
    } else if (state.adminTab === 'products') {
      const prodRows = [];
      for (const p of state.products) {
        if (p.variations.length) {
          for (const v of p.variations) {
            prodRows.push([
              `${p.name} (${v.label})`,
              v.sku || p.sku || '—',
              money(v.price),
              String(v.stock_quantity),
              String(v.reserved_quantity),
              el('strong', { text: String(v.available_stock) })
            ]);
          }
        } else {
          prodRows.push([
            p.name,
            p.sku || '—',
            money(p.price),
            String(p.stock_quantity),
            String(p.reserved_quantity),
            el('strong', { text: String(p.available_stock) })
          ]);
        }
      }
      tabBody = renderResponsiveTable(
        t('tabProducts'),
        [t('colProduct'), 'SKU', t('colPrice'), t('colPhysical'), t('reservedInLives'), t('availableStock')],
        prodRows
      );
    } else if (state.adminTab === 'customers') {
      tabBody = renderResponsiveTable(
        t('tabCustomers'),
        [t('colName'), 'Instagram', 'WhatsApp', 'E-mail', t('fieldAddress')],
        state.customers.map((c) => [
          c.name,
          c.instagram || '—',
          c.phone || '—',
          c.email || '—',
          c.address || '—'
        ])
      );
    } else {
      const totalRev = Math.max(0.01, Number(s.total_revenue || 0));
      const bar = (label, value) => {
        const pct = Math.min(100, Math.round((Number(value || 0) / totalRev) * 100));
        return el('div', { className: 'lsw-bar-row' }, [
          el('div', { style: 'display:flex;justify-content:space-between;font-size:0.9rem;' }, [
            el('strong', { text: label }),
            el('span', { text: `${money(value)} (${pct}%)` })
          ]),
          el('div', { className: 'lsw-bar-track' }, [
            el('div', { className: 'lsw-bar-fill', style: `width: ${pct}%;` })
          ])
        ]);
      };

      tabBody = el('div', { style: 'display:grid;gap:1rem;' }, [
        el('div', { className: 'lsw-card' }, [
          el('h2', { className: 'lsw-card-title', style: 'margin-bottom:0.85rem;', text: t('tabReports') }),
          bar(t('kpiLiveVsStore'), s.live_revenue),
          bar(t('navStore'), s.store_revenue),
          bar(t('kpiPixVsCard'), s.pix_revenue),
          bar(t('cardOption'), s.card_revenue)
        ]),
        renderResponsiveTable(
          t('tabProducts'),
          [t('colProduct'), t('colQty'), t('colTotal')],
          (rep.top_products || []).map((tp) => [tp.name, String(tp.qty), money(tp.revenue)])
        )
      ]);
    }

    return el('div', {}, [
      el('div', { className: 'lsw-page-header' }, [
        el('div', {}, [
          el('h1', { text: t('adminTitle') }),
          el('p', { className: 'lsw-subtitle', text: t('adminSubtitle') })
        ]),
        el('div', { className: 'lsw-btn-row' }, [
          el('button', { type: 'button', className: 'lsw-btn lsw-btn-primary', text: t('newProductBtn'), onClick: openNewProductModal }),
          el('button', { type: 'button', className: 'lsw-btn', text: t('newCustomerBtn'), onClick: openNewCustomerModal })
        ])
      ]),
      kpis,
      tabBar,
      tabBody
    ]);
  }

  // ==================== VIEW 5: DEDICATED CUSTOMER PORTAL ====================
  function renderPortalView() {
    if (state.portalTab === 'store') {
      return renderStoreView();
    }

    const portal = state.portalData;
    const customer = portal ? portal.customer : null;
    const orders = portal ? (portal.orders || []) : [];
    const openBags = orders.filter((o) => o.status === 'pending' || o.status === 'on-hold');
    const pastOrders = orders.filter((o) => o.status === 'processing' || o.status === 'completed' || o.status === 'cancelled');

    const queryIn = el('input', {
      id: 'portal-lookup',
      type: 'text',
      className: 'lsw-input',
      value: state.portalQuery,
      placeholder: '@maricosta.sp / 5511988776655 / email'
    });

    const lookupCard = el('div', { className: 'lsw-card', style: 'margin-bottom: 1.25rem;' }, [
      el('form', {
        onSubmit: async (e) => {
          e.preventDefault();
          state.portalQuery = queryIn.value.trim();
          state.portalCustomerId = 0;
          await loadAndRender();
        }
      }, [
        el('div', { className: 'lsw-field' }, [
          el('label', { for: 'portal-lookup', text: t('portalFindLabel') }),
          el('div', { className: 'lsw-btn-row' }, [
            el('div', { style: 'flex:1;min-width:220px;' }, [queryIn]),
            el('button', { type: 'submit', className: 'lsw-btn lsw-btn-primary', text: t('portalFindBtn') })
          ])
        ])
      ]),
      state.customers.length
        ? el('div', {}, [
            el('div', { className: 'lsw-hint', style: 'margin-bottom:0.45rem;', text: t('portalQuickSwitch') }),
            el('div', { className: 'lsw-chip-row', style: 'margin-bottom:0;' }, state.customers.slice(0, 6).map((c) =>
              el('button', {
                type: 'button',
                className: 'lsw-chip',
                'aria-pressed': customer && Number(customer.id) === Number(c.id) ? 'true' : 'false',
                text: `👤 ${c.name}${c.instagram ? ' (' + c.instagram + ')' : ''}`,
                onClick: async () => {
                  state.portalQuery = '';
                  state.portalCustomerId = Number(c.id);
                  localStorage.setItem('lsw_portal_cid', String(c.id));
                  await loadAndRender();
                }
              })
            ))
          ])
        : null
    ]);

    const renderCustomerOrderCard = (order, isOpen) => {
      const rem = formatRemaining(order.reservation_expiry);
      return el('article', { className: 'lsw-live-order-card' }, [
        el('div', { className: 'lsw-live-order-top' }, [
          el('div', {}, [
            el('div', { className: 'lsw-btn-row' }, [
              el('strong', { style: 'font-size:1.05rem;', text: `${order.order_number} · ${money(order.total)}` }),
              el('span', { className: `lsw-badge ${order.source === 'live' ? 'lsw-badge-live' : 'lsw-badge-primary'}`, text: order.source === 'live' ? t('sourceLive') : t('sourceWeb') }),
              buildOrderStatusBadge(order)
            ]),
            el('div', { className: 'lsw-hint', text: `${order.delivery_method === 'pickup' ? pickupOptionText() : deliveryOptionText()}` })
          ]),
          el('div', { className: 'lsw-order-inline-actions' }, [
            isOpen
              ? el('span', {
                  className: `lsw-badge ${rem.expired ? 'lsw-badge-expired' : 'lsw-badge-live'}`,
                  dataset: { expiry: order.reservation_expiry || '' },
                  text: rem.expired ? `⚠ ${rem.text}` : `⏳ ${rem.text}`
                })
              : null,
            isOpen && order.checkout_token
              ? el('button', {
                  type: 'button',
                  className: 'lsw-btn lsw-btn-success lsw-btn-sm',
                  text: t('portalPayNow'),
                  onClick: () => setView('checkout', { token: order.checkout_token })
                })
              : null
          ])
        ]),
        el('div', { className: 'lsw-order-items-edit' }, order.items.map((it) =>
          el('div', { className: 'lsw-order-item-row', style: 'grid-template-columns: auto minmax(0, 1fr) auto;' }, [
            buildProductSvg(it.name, 34),
            el('strong', { text: `${it.qty}x ${it.name}` }),
            el('strong', { text: money(it.line_total) })
          ])
        )),
        !isOpen && order.pix_code
          ? el('div', { className: 'lsw-pix-box', style: 'margin-top:0.5rem;' }, [
              buildPixQrSvg(order.pix_code),
              el('div', {}, [
                el('strong', { text: t('pixCodeLabel') }),
                el('div', { className: 'lsw-code-box', text: order.pix_code })
              ])
            ])
          : null
      ]);
    };

    return el('div', {}, [
      el('div', { className: 'lsw-page-header' }, [
        el('div', {}, [
          el('h1', { text: customer ? `👋 ${customer.name}` : t('portalTitle') }),
          el('p', { className: 'lsw-subtitle', text: t('portalSubtitle') })
        ]),
        el('button', {
          type: 'button',
          className: 'lsw-btn lsw-btn-primary',
          text: `🛍️ ${t('portalTabStore')}`,
          onClick: () => {
            state.portalTab = 'store';
            render();
          }
        })
      ]),
      lookupCard,
      el('section', { className: 'lsw-card lsw-active-orders-panel' }, [
        el('div', { className: 'lsw-card-header' }, [
          el('h2', { className: 'lsw-card-title', text: `⏳ ${t('portalOpenBags')} (${openBags.length})` })
        ]),
        el('div', { className: 'lsw-order-list' },
          openBags.length
            ? openBags.map((o) => renderCustomerOrderCard(o, true))
            : [el('p', { className: 'lsw-subtitle', text: t('portalNoOrders') })]
        )
      ]),
      el('section', { className: 'lsw-card' }, [
        el('div', { className: 'lsw-card-header' }, [
          el('h2', { className: 'lsw-card-title', text: `📦 ${t('portalHistory')} (${pastOrders.length})` })
        ]),
        el('div', { className: 'lsw-order-list' },
          pastOrders.length
            ? pastOrders.map((o) => renderCustomerOrderCard(o, false))
            : [el('p', { className: 'lsw-subtitle', text: t('portalNoOrders') })]
        )
      ])
    ]);
  }

  function render() {
    document.title = state.portalMode || state.view === 'portal'
      ? `${t('portalTitle')} — ${t('brandTitle')}`
      : `${t('brandTitle')} — ${t('liveTitle')}`;

    let content = null;
    if (state.view === 'portal') content = renderPortalView();
    else if (state.view === 'store') content = renderStoreView();
    else if (state.view === 'checkout') content = renderCheckoutView();
    else if (state.view === 'admin') content = renderAdminView();
    else content = renderLiveView();

    root.replaceChildren(
      renderTopbar(),
      el('main', { className: 'lsw-main' }, [
        state.portalMode || state.view === 'portal' ? null : renderFlowStrip(),
        content
      ])
    );
  }

  loadAndRender();
})();
