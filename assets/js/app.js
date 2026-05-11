// ============================================================
// PRODUKTE — aus Ordner Produkte/ via scripts/build-catalog.mjs → catalog-products.generated.js
// ============================================================
const PRODUCTS =
  typeof window !== 'undefined' &&
  Array.isArray(window.CATALOG_PRODUCTS) &&
  window.CATALOG_PRODUCTS.length > 0
    ? window.CATALOG_PRODUCTS
    : [];

const CAT_NAMES = { stuehle: 'Stühle', tische: 'Tische', stauraum: 'Stauraum', lobby: 'Lobby & Empfang', zubehoer: 'Zubehör' };

/** Platzhalter — pro Posten optional `images: ['/pfad/a.jpg', …]` in PRODUCTS setzen */
const CATALOG_PLACEHOLDER_IMAGES = [
  '/assets/images/catalog/ph-1.svg',
  '/assets/images/catalog/ph-2.svg',
  '/assets/images/catalog/ph-3.svg'
];

function escapeHtml(str) {
  if (str == null) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function getProductGallery(p) {
  const raw = p.images;
  if (Array.isArray(raw) && raw.length > 0) {
    return raw.map((item, i) => {
      if (typeof item === 'string') return { src: item, alt: `${p.title} – Bild ${i + 1}` };
      return { src: item.src, alt: item.alt || `${p.title} – Bild ${i + 1}` };
    });
  }
  return CATALOG_PLACEHOLDER_IMAGES.map((src, i) => ({ src, alt: `${p.title} – Bild ${i + 1}` }));
}

/** Warenkorb / Tabelle: echte Farbe statt Platzhalter „—“ */
function isPlaceholderColor(c) {
  if (c == null) return true;
  const t = String(c).trim();
  return !t || /^[—\u2013\u2014\-–]+$/u.test(t) || /^n\.?a\.?$/i.test(t);
}

function inferColorFromVariantLabel(sizeStr) {
  if (!sizeStr) return '';
  let t = String(sizeStr).trim().replace(/\s*\([^)]*\)\s*$/, '').trim();
  const tokens = t.split(/\s+/).filter(Boolean);
  if (tokens.length < 2) return '';
  const last = tokens[tokens.length - 1].replace(/[.,;:]+$/, '');
  if (/^(neu|secondhand)$/i.test(last)) return '';
  if (last.length >= 2 && last.length <= 48 && /[a-zäöüß]/i.test(last) && !/^[\d.x×/,]+$/i.test(last)) return last;
  return '';
}

function colorFromProductSpecs(p) {
  if (!p?.specs?.length) return '';
  const keys = ['farbe', 'bezug', 'sitz/gestell', 'sitzfläche', 'rückenlehne', 'bezugsfarbe'];
  for (const [k, val] of p.specs) {
    const kl = k.toLowerCase();
    if (keys.some(w => kl === w || kl.includes(w))) return String(val).trim();
  }
  return '';
}

function getDisplayColor(p, v) {
  let c = (v.color != null ? String(v.color) : '').trim();
  if (!isPlaceholderColor(c)) return c;
  c = inferColorFromVariantLabel(v.size);
  if (c) return c;
  if (p) c = colorFromProductSpecs(p);
  return c || '—';
}

/** Klartext Größe · Farbe (für Anfrage / Konsole) */
function formatVariantPlain(p, v) {
  const sz = (v.size || '').trim();
  const col = getDisplayColor(p, v);
  if (isPlaceholderColor(col)) return sz;
  try {
    if (new RegExp(col.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'i').test(sz)) return sz;
  } catch {
    /* ignore */
  }
  return `${sz} · ${col}`;
}

/** Escaped für innerHTML */
function formatVariantLineHtml(p, v) {
  return escapeHtml(formatVariantPlain(p, v));
}

// ============================================================
// FORMAT HELPERS
// ============================================================
const MWST_RATE = 0.19;
const fmtEUR = n => n.toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
const calcMwst = netto => netto * MWST_RATE;
const calcBrutto = netto => netto * (1 + MWST_RATE);

// ============================================================
// CART — localStorage-basiert
// ============================================================
const Cart = {
  KEY: 'kd-cart-v1',
  get() { try { return JSON.parse(localStorage.getItem(this.KEY) || '[]'); } catch { return []; } },
  /** Entfernt Zeilen zu nicht mehr existierenden Produkten/Varianten (z. B. nach Katalog-Wechsel). */
  sanitize() {
    const items = this.get();
    const next = items.filter(i => this.getProduct(i.pid) && this.getVariant(i.pid, i.vidx));
    if (next.length !== items.length) localStorage.setItem(this.KEY, JSON.stringify(next));
    return next;
  },
  set(items) { localStorage.setItem(this.KEY, JSON.stringify(items)); this.refresh(); },
  add(pid, vidx, qty = 1) {
    const items = this.get();
    const ex = items.find(i => i.pid === pid && i.vidx === vidx);
    const max = this.getVariant(pid, vidx)?.stock || 0;
    if (ex) ex.qty = Math.min(ex.qty + qty, max);
    else items.push({ pid, vidx, qty: Math.min(qty, max) });
    this.set(items);
  },
  update(pid, vidx, qty) {
    if (qty <= 0) return this.remove(pid, vidx);
    const items = this.get();
    const item = items.find(i => i.pid === pid && i.vidx === vidx);
    const max = this.getVariant(pid, vidx)?.stock || 0;
    if (item) { item.qty = Math.min(qty, max); this.set(items); }
  },
  remove(pid, vidx) { this.set(this.get().filter(i => !(i.pid === pid && i.vidx === vidx))); },
  clear() { this.set([]); },
  count() { return this.get().reduce((s, i) => s + i.qty, 0); },
  positions() { return this.get().length; },
  total() { return this.get().reduce((s, i) => { const v = this.getVariant(i.pid, i.vidx); return s + (v ? v.price * i.qty : 0); }, 0); },
  getProduct(pid) { return PRODUCTS.find(p => p.id === pid); },
  getVariant(pid, vidx) { return this.getProduct(pid)?.variants[vidx]; },
  getQty(pid, vidx) { return this.get().find(i => i.pid === pid && i.vidx === vidx)?.qty || 0; },
  refresh() {
    this.sanitize();
    const badge = document.getElementById('cart-badge');
    if (!badge) return;
    const n = this.positions();
    badge.textContent = n;
    badge.classList.toggle('show', n > 0);
  }
};

// ============================================================
// NAVIGATION
// ============================================================
function scrollToId(id) {
  closeMobileNav();
  document.getElementById(id)?.scrollIntoView({ behavior: 'smooth' });
}

function toggleMobileNav() {
  const nav = document.querySelector('.nav');
  const toggle = document.querySelector('.nav-toggle');
  const isOpen = nav?.classList.toggle('open');
  toggle?.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
  toggle?.setAttribute('aria-label', isOpen ? 'Menü schließen' : 'Menü öffnen');
}
function closeMobileNav() {
  const nav = document.querySelector('.nav');
  const toggle = document.querySelector('.nav-toggle');
  nav?.classList.remove('open');
  toggle?.setAttribute('aria-expanded', 'false');
  toggle?.setAttribute('aria-label', 'Menü öffnen');
}

function openModal(id) {
  const m = document.getElementById(id);
  if (!m) return;
  m.classList.add('show');
  m.setAttribute('aria-hidden', 'false');
  document.body.classList.add('modal-open');
  // Fokus auf den Schließen-Button setzen für Tastaturnutzer
  setTimeout(() => m.querySelector('.modal-close')?.focus(), 50);
}
function closeModal(id) {
  const m = document.getElementById(id);
  if (!m) return;
  if (id === 'modal-product') {
    modalGalleryPid = null;
    const lb = document.getElementById('modal-lightbox');
    if (lb?.classList.contains('show')) {
      lb.classList.remove('show');
      lb.setAttribute('aria-hidden', 'true');
    }
  }
  m.classList.remove('show');
  m.setAttribute('aria-hidden', 'true');
  if (!document.querySelector('.modal.show')) document.body.classList.remove('modal-open');
}
document.addEventListener('keydown', e => {
  const lightbox = document.getElementById('modal-lightbox');
  if (lightbox?.classList.contains('show') && (e.key === 'ArrowLeft' || e.key === 'ArrowRight')) {
    e.preventDefault();
    stepProductLightbox(e.key === 'ArrowLeft' ? -1 : 1);
    return;
  }
  if (e.key === 'Escape') {
    const open = document.querySelectorAll('.modal.show');
    if (open.length > 0) closeModal(open[open.length - 1].id);
    else closeMobileNav();
  }
});

// ============================================================
// PRODUKT-POPUP + LIGHTBOX
// ============================================================
let modalGalleryPid = null;
let modalGalleryIndex = 0;
const lightboxState = { items: [], index: 0 };

function openProductModal(id) {
  closeMobileNav();
  renderProductModal(id);
  openModal('modal-product');
}

function closeProductModal() {
  closeModal('modal-product');
}

function renderProductModal(pid) {
  const p = Cart.getProduct(pid);
  const body = document.getElementById('modal-product-body');
  if (!p || !body) return;
  modalGalleryPid = pid;
  modalGalleryIndex = 0;
  const images = getProductGallery(p);
  lightboxState.items = images;
  lightboxState.index = 0;

  body.innerHTML = `
    <div class="product-modal-head">
      <span class="eyebrow">${escapeHtml(CAT_NAMES[p.cat])}</span>
      <h2 id="modal-product-title" class="product-modal-title">${escapeHtml(p.title)}</h2>
      <p class="lead" style="margin-bottom:0;font-size:1.05rem;line-height:1.55">${escapeHtml(p.shortSpec)}</p>
    </div>
    <div class="product-modal-layout">
      <div class="product-modal-gallery">
        <button type="button" class="product-modal-main" onclick="openProductLightboxCurrent()" aria-label="Aktuelles Bild in Großansicht öffnen">
          <img id="product-gallery-main-img" src="${escapeHtml(images[0].src)}" alt="${escapeHtml(images[0].alt)}" width="1200" height="900" decoding="async">
          <span class="product-modal-zoom-hint">Größer anzeigen</span>
        </button>
        <div class="product-modal-thumbs">
          ${images.map((img, i) => `
            <button type="button" class="product-modal-thumb${i === 0 ? ' active' : ''}" data-idx="${i}"
              onclick="selectProductGalleryIndex(${i})" aria-label="Vorschau Bild ${i + 1} von ${images.length}, ${escapeHtml(img.alt)}"
              ondblclick="openProductLightboxAt(${i})" title="Doppelklick für sofortige Großansicht">
              <img src="${escapeHtml(img.src)}" alt="" loading="lazy" width="144" height="144" decoding="async">
            </button>`).join('')}
        </div>
        <p style="font-size:0.78rem;color:var(--ink-soft);margin:0;line-height:1.4">Vorschaubild antippen wechselt die große Ansicht; darauf tippen öffnet die Vollansicht. Doppelklick auf ein Vorschaubild öffnet direkt die Vollansicht. Im Vollbild: Pfeiltasten oder die Seitenpfeile.</p>
      </div>
      <div class="product-modal-detail">
        <div class="specs">
          ${p.specs.map(s => `<div class="specs-row"><span class="specs-label">${escapeHtml(s[0])}</span><span class="specs-value">${escapeHtml(s[1])}</span></div>`).join('')}
        </div>
        <table class="variants">
          <thead><tr><th>Größe</th><th>Farbe</th><th>Preis (netto)</th><th>Lager</th><th>Menge</th></tr></thead>
          <tbody>${p.variants.map((v, i) => renderVRow(p.id, i, v)).join('')}</tbody>
        </table>
      </div>
    </div>
  `;
}

function selectProductGalleryIndex(i) {
  if (!modalGalleryPid) return;
  const p = Cart.getProduct(modalGalleryPid);
  if (!p) return;
  const images = getProductGallery(p);
  modalGalleryIndex = Math.max(0, Math.min(i, images.length - 1));
  const g = images[modalGalleryIndex];
  const main = document.getElementById('product-gallery-main-img');
  if (main) {
    main.src = g.src;
    main.alt = g.alt;
  }
  document.querySelectorAll('.product-modal-thumb').forEach((el, idx) => {
    el.classList.toggle('active', idx === modalGalleryIndex);
  });
}

function openProductLightboxAt(i) {
  const p = Cart.getProduct(modalGalleryPid);
  if (!p) return;
  lightboxState.items = getProductGallery(p);
  lightboxState.index = Math.max(0, Math.min(i, lightboxState.items.length - 1));
  syncLightboxUI();
  openModal('modal-lightbox');
  setTimeout(() => document.querySelector('#modal-lightbox .lightbox-close')?.focus(), 50);
}

function openProductLightboxCurrent() {
  openProductLightboxAt(modalGalleryIndex);
}

function syncLightboxUI() {
  const items = lightboxState.items;
  const i = lightboxState.index;
  const img = document.getElementById('lightbox-img');
  const cap = document.getElementById('lightbox-caption');
  const prev = document.querySelector('.lightbox-prev');
  const next = document.querySelector('.lightbox-next');
  if (!img || !items.length) return;
  const cur = items[i];
  img.src = cur.src;
  img.alt = cur.alt;
  if (cap) cap.textContent = `Bild ${i + 1} von ${items.length} — ${cur.alt}`;
  const single = items.length <= 1;
  if (prev) prev.disabled = single;
  if (next) next.disabled = single;
}

function stepProductLightbox(delta) {
  const n = lightboxState.items.length;
  if (n <= 1) return;
  lightboxState.index = (lightboxState.index + delta + n) % n;
  syncLightboxUI();
}

function productCardKeydown(e, id) {
  if (e.key === 'Enter' || e.key === ' ') {
    e.preventDefault();
    openProductModal(id);
  }
}

// ============================================================
// CATALOG RENDER
// ============================================================
function productFromPrice(p) {
  const prices = (p.variants || []).map(v => v.price).filter(n => Number.isFinite(n) && n > 0);
  if (!prices.length) return Infinity;
  return Math.min(...prices);
}

function getCatalogSortMode() {
  return document.querySelector('.sort-btn.active')?.dataset.sort || 'default';
}

function applyCatalogSort(list, sort) {
  const arr = [...list];
  if (sort === 'price-asc') {
    arr.sort((a, b) => {
      const d = productFromPrice(a) - productFromPrice(b);
      if (d !== 0) return d;
      return (a.title || '').localeCompare(b.title || '', 'de');
    });
  } else if (sort === 'price-desc') {
    arr.sort((a, b) => {
      const d = productFromPrice(b) - productFromPrice(a);
      if (d !== 0) return d;
      return (a.title || '').localeCompare(b.title || '', 'de');
    });
  }
  return arr;
}

function renderCatalog(filter) {
  const grid = document.getElementById('catalog');
  if (!grid) return;
  let list = filter === 'all' ? PRODUCTS : PRODUCTS.filter(p => p.cat === filter);
  list = applyCatalogSort(list, getCatalogSortMode());
  const countEl = document.getElementById('visible-count');
  if (countEl) countEl.textContent = String(list.length);

  grid.innerHTML = list.map(p => {
    const isMulti = p.variants.length > 1;
    const fromPrice = Math.min(...p.variants.map(v => v.price));
    const stock = p.variants.reduce((s, v) => s + v.stock, 0);
    const gallery = getProductGallery(p);
    const thumb = gallery[0];
    const hasPhoto = Boolean(thumb?.src);
    const imgCls = hasPhoto ? 'product-img product-img--photo' : 'product-img';

    return `
      <article class="product" data-id="${p.id}">
        <div class="product-head" role="button" tabindex="0" onclick="openProductModal('${p.id}')" onkeydown="productCardKeydown(event, '${p.id}')"
          aria-label="Details und Bilder zu ${escapeHtml(p.title)} öffnen">
          <div class="${imgCls}">
            ${hasPhoto ? `<img class="product-thumb" src="${escapeHtml(thumb.src)}" alt="${escapeHtml(thumb.alt)}" loading="lazy" width="280" height="280" decoding="async">` : ''}
            <span class="product-tag">${escapeHtml(p.tag)}</span>
            <span class="product-mono">${escapeHtml(p.mono)}</span>
          </div>
          <div class="product-info">
            <span class="product-cat">${escapeHtml(CAT_NAMES[p.cat])}</span>
            <h4 class="product-title">${escapeHtml(p.title)}</h4>
            <p class="product-spec">${escapeHtml(p.shortSpec)}</p>
            <div class="product-foot">
              <span class="product-meta">
                ${isMulti ? `${p.variants.length} Varianten` : `${stock} Stück`}
                <span class="product-meta-from"> · ab ${fmtEUR(fromPrice)} netto</span>
              </span>
              <span class="product-toggle">Details &amp; Bilder</span>
            </div>
          </div>
        </div>
      </article>
    `;
  }).join('');
}

function renderVRow(pid, idx, v) {
  const p = Cart.getProduct(pid);
  const qty = Cart.getQty(pid, idx);
  const inCart = qty > 0;
  const colorCell = p ? getDisplayColor(p, v) : (v.color || '—');
  return `
    <tr data-pid="${pid}" data-vidx="${idx}" class="${inCart ? 'in-cart' : ''}">
      <td class="v-size">${escapeHtml(v.size)}</td>
      <td class="v-color">${escapeHtml(colorCell)}</td>
      <td class="v-price">${fmtEUR(v.price)}</td>
      <td class="v-stock">${v.stock} St.</td>
      <td>
        ${inCart
          ? `<div class="qty" onclick="event.stopPropagation()">
              <button type="button" onclick="changeQty('${pid}', ${idx}, -1)">−</button>
              <input type="number" value="${qty}" min="0" max="${v.stock}" onchange="setQty('${pid}', ${idx}, this.value)" onclick="event.stopPropagation()">
              <button type="button" onclick="changeQty('${pid}', ${idx}, +1)" ${qty >= v.stock ? 'disabled' : ''}>+</button>
            </div>`
          : `<div class="v-add-cell" onclick="event.stopPropagation()">
              <input type="number" class="v-qty-pre" min="1" max="${v.stock}" value="1" inputmode="numeric"
                aria-label="Menge für diese Variante"
                onkeydown="if(event.key==='Enter'){event.preventDefault();addToCart(event,'${pid}',${idx})}">
              <button type="button" class="v-btn" onclick="addToCart(event, '${pid}', ${idx})">In Warenkorb</button>
            </div>`
        }
      </td>
    </tr>
  `;
}

function addToCart(e, pid, idx) {
  e.stopPropagation();
  const tr = e.target.closest('tr');
  const inp = tr?.querySelector('.v-qty-pre');
  const max = Cart.getVariant(pid, idx)?.stock || 0;
  let n = parseInt(inp?.value, 10);
  if (!Number.isFinite(n) || n < 1) n = 1;
  n = Math.min(n, max);
  if (inp) inp.value = String(n);
  Cart.add(pid, idx, n);
  refreshRow(pid, idx);
}
function changeQty(pid, idx, delta) {
  Cart.update(pid, idx, Cart.getQty(pid, idx) + delta);
  refreshRow(pid, idx);
}
function setQty(pid, idx, val) {
  Cart.update(pid, idx, parseInt(val, 10) || 0);
  refreshRow(pid, idx);
}
function refreshRow(pid, idx) {
  const sel = `tr[data-pid="${pid}"][data-vidx="${idx}"]`;
  const row =
    document.querySelector(`#modal-product ${sel}`) ||
    document.querySelector(`.product[data-id="${pid}"] ${sel}`);
  if (row) row.outerHTML = renderVRow(pid, idx, Cart.getVariant(pid, idx));
  if (document.getElementById('modal-cart')?.classList.contains('show')) renderCart();
}

// ============================================================
// CART MODAL RENDER
// ============================================================
function openCart() { renderCart(); openModal('modal-cart'); }

function renderCart() {
  const body = document.getElementById('cart-body');
  if (!body) return;
  Cart.sanitize();
  const items = Cart.get();
  if (items.length === 0) {
    Cart.refresh();
    body.innerHTML = `
      <div class="cart-empty">
        <div class="cart-empty-icon">∅</div>
        <h3>Ihr Warenkorb ist leer.</h3>
        <p>Wählen Sie zunächst Posten aus dem Katalog.</p>
        <button class="btn btn-outline" onclick="closeModal('modal-cart')">Zum Katalog</button>
      </div>`;
    return;
  }
  body.innerHTML = `
    <table class="cart-table">
      <thead><tr><th></th><th>Posten</th><th>Einzelpreis (netto)</th><th>Menge</th><th>Summe (netto)</th><th></th></tr></thead>
      <tbody>${items.map(it => renderCartRow(it)).join('')}</tbody>
    </table>
    <div class="cart-summary">
      <div class="cart-summary-row"><span style="color: var(--ink-soft);">Positionen</span><span style="font-family: var(--display); font-weight: 500;">${items.length}</span></div>
      <div class="cart-summary-row"><span style="color: var(--ink-soft);">Stück gesamt</span><span style="font-family: var(--display); font-weight: 500;">${Cart.count()}</span></div>
      <div class="cart-summary-row" style="padding-top: 0.85rem; margin-top: 0.4rem; border-top: 1px solid var(--line);"><span style="color: var(--ink-soft);">Netto-Summe</span><span style="font-family: var(--display); font-weight: 500;">${fmtEUR(Cart.total())}</span></div>
      <div class="cart-summary-row"><span style="color: var(--ink-soft);">zzgl. MwSt. 19 %</span><span style="font-family: var(--display); font-weight: 500;">${fmtEUR(calcMwst(Cart.total()))}</span></div>
      <div class="cart-summary-row total"><span>Brutto-Summe</span><span>${fmtEUR(calcBrutto(Cart.total()))}</span></div>
    </div>
    <div class="cart-note">Verkauf ausschließlich an Unternehmer im Sinne von § 14 BGB. Alle Preise verstehen sich in Euro netto zzgl. gesetzlicher Mehrwertsteuer (19 %). Preise indikativ — finale Konditionen werden nach individueller Prüfung in schriftlichem Angebot bestätigt.</div>
    <div class="cart-actions">
      <button class="btn btn-outline" onclick="closeModal('modal-cart')">← Weiter einkaufen</button>
      <button class="btn" onclick="closeModal('modal-cart'); setTimeout(openAnfrage, 200)">Zur Anfrage →</button>
    </div>
  `;
}
function renderCartThumb(p) {
  const g = getProductGallery(p);
  const first = g[0];
  if (first?.src) {
    return `<div class="cart-item-img cart-item-img--photo"><img src="${escapeHtml(first.src)}" alt="${escapeHtml(first.alt || p.title)}" loading="lazy" width="120" height="120" decoding="async"></div>`;
  }
  return `<div class="cart-item-img" aria-hidden="true">${escapeHtml(p.mono)}</div>`;
}

function renderCartRow(it) {
  const p = Cart.getProduct(it.pid), v = Cart.getVariant(it.pid, it.vidx);
  if (!p || !v) return '';
  return `
    <tr>
      <td>${renderCartThumb(p)}</td>
      <td>
        <div class="cart-item-cat">${escapeHtml(CAT_NAMES[p.cat])}</div>
        <div class="cart-item-title">${escapeHtml(p.title)}</div>
        <div class="cart-item-variant">${formatVariantLineHtml(p, v)}</div>
      </td>
      <td class="cart-price">${fmtEUR(v.price)}</td>
      <td>
        <div class="qty">
          <button onclick="changeCartQty('${it.pid}', ${it.vidx}, -1)">−</button>
          <input type="number" value="${it.qty}" min="0" max="${v.stock}" onchange="setCartQty('${it.pid}', ${it.vidx}, this.value)">
          <button onclick="changeCartQty('${it.pid}', ${it.vidx}, +1)" ${it.qty >= v.stock ? 'disabled' : ''}>+</button>
        </div>
      </td>
      <td class="cart-subtotal">${fmtEUR(v.price * it.qty)}</td>
      <td><button class="cart-remove" onclick="removeFromCart('${it.pid}', ${it.vidx})">×</button></td>
    </tr>
  `;
}
function changeCartQty(pid, idx, d) { Cart.update(pid, idx, Cart.getQty(pid, idx) + d); renderCart(); refreshRow(pid, idx); }
function setCartQty(pid, idx, v) { Cart.update(pid, idx, parseInt(v, 10) || 0); renderCart(); refreshRow(pid, idx); }
function removeFromCart(pid, idx) { Cart.remove(pid, idx); renderCart(); refreshRow(pid, idx); }

// ============================================================
// ANFRAGE MODAL RENDER
// ============================================================
function openAnfrage() {
  renderAnfrage();
  openModal('modal-anfrage');
}
function renderAnfrage() {
  const body = document.getElementById('anfrage-body');
  if (!body) return;
  Cart.sanitize();
  const items = Cart.get();
  if (items.length === 0) {
    Cart.refresh();
    body.innerHTML = `<div class="cart-empty"><div class="cart-empty-icon">∅</div><h3>Kein Warenkorb vorhanden.</h3><button class="btn btn-outline" onclick="closeModal('modal-anfrage')">Schließen</button></div>`;
    return;
  }
  body.innerHTML = `
    <div class="anfrage-layout">
      <form id="anfrage-form" onsubmit="submitAnfrage(event)">

        <div class="form-section">
          <div class="form-section-head"><span class="form-section-num">i</span><h3>Rechnungsdaten</h3></div>
          <p class="form-section-meta">Angaben zum Unternehmen, an das die Rechnung gestellt wird.</p>
          <div class="form-row-2-1">
            <div class="form-field"><label>Firma / Unternehmen<span class="required">*</span></label><input name="firma" required></div>
            <div class="form-field"><label>Rechtsform</label>
              <select name="rechtsform"><option value="">Bitte wählen</option><option>GmbH</option><option>GmbH & Co. KG</option><option>UG</option><option>AG</option><option>OHG</option><option>KG</option><option>Einzelunternehmen</option><option>Freiberufler</option><option>Sonstige</option></select>
            </div>
          </div>
          <div class="form-row">
            <div class="form-field"><label>USt-IdNr.</label><input name="ustid" placeholder="DE123456789"></div>
            <div class="form-field"><label>Handelsregister-Nr.</label><input name="hrb" placeholder="HRB 12345 B"></div>
          </div>
          <div class="form-row-2-1">
            <div class="form-field"><label>Straße<span class="required">*</span></label><input name="strasse" required></div>
            <div class="form-field"><label>Hausnummer<span class="required">*</span></label><input name="hausnr" required></div>
          </div>
          <div class="form-row-3">
            <div class="form-field"><label>PLZ<span class="required">*</span></label><input name="plz" required></div>
            <div class="form-field"><label>Ort<span class="required">*</span></label><input name="ort" required></div>
            <div class="form-field"><label>Land<span class="required">*</span></label>
              <select name="land" required><option value="DE" selected>Deutschland</option><option value="AT">Österreich</option><option value="CH">Schweiz</option><option value="OTHER">Sonstige (EU)</option></select>
            </div>
          </div>
        </div>

        <div class="form-section">
          <div class="form-section-head"><span class="form-section-num">ii</span><h3>Ansprechpartner</h3></div>
          <div class="form-row-3">
            <div class="form-field"><label>Anrede</label>
              <select name="anrede"><option value="">Bitte wählen</option><option>Herr</option><option>Frau</option><option>Divers</option><option>Keine Angabe</option></select>
            </div>
            <div class="form-field"><label>Vorname<span class="required">*</span></label><input name="vorname" required></div>
            <div class="form-field"><label>Nachname<span class="required">*</span></label><input name="nachname" required></div>
          </div>
          <div class="form-row">
            <div class="form-field"><label>Position / Funktion</label><input name="position" placeholder="z. B. Einkauf, Geschäftsführung"></div>
            <div class="form-field"><label>E-Mail<span class="required">*</span></label><input type="email" name="email" required></div>
          </div>
          <div class="form-field form-field-full"><label>Telefon<span class="required">*</span></label><input type="tel" name="telefon" required placeholder="+49 ..."></div>
        </div>

        <div class="form-section">
          <div class="form-section-head"><span class="form-section-num">iii</span><h3>Abholung / Lieferung</h3></div>
          <div class="radio-group">
            <label><input type="radio" name="versand" value="abholung" checked><span><strong>Selbstabholung am Lagerstandort</strong><br><span class="radio-meta">Berlin-Brandenburg · Termin nach Vereinbarung</span></span></label>
            <label><input type="radio" name="versand" value="liefer-rechnung" onchange="document.getElementById('liefer-fields').style.display='none'"><span><strong>Lieferung an Rechnungsadresse</strong><br><span class="radio-meta">Speditionskosten separat ausgewiesen</span></span></label>
            <label><input type="radio" name="versand" value="liefer-abweichend" onchange="document.getElementById('liefer-fields').style.display='block'"><span><strong>Lieferung an abweichende Adresse</strong></span></label>
          </div>
          <div id="liefer-fields" style="display: none;">
            <div class="form-field form-field-full"><label>Firma / Empfänger</label><input name="liefer-firma"></div>
            <div class="form-row-2-1">
              <div class="form-field"><label>Straße</label><input name="liefer-strasse"></div>
              <div class="form-field"><label>Hausnummer</label><input name="liefer-hausnr"></div>
            </div>
            <div class="form-row-3">
              <div class="form-field"><label>PLZ</label><input name="liefer-plz"></div>
              <div class="form-field"><label>Ort</label><input name="liefer-ort"></div>
              <div class="form-field"><label>Land</label>
                <select name="liefer-land"><option value="DE" selected>Deutschland</option><option value="AT">Österreich</option><option value="CH">Schweiz</option></select>
              </div>
            </div>
          </div>
        </div>

        <div class="form-section">
          <div class="form-section-head"><span class="form-section-num">iv</span><h3>Anmerkungen</h3></div>
          <p class="form-section-meta">Zeitschiene, Komplettübernahme-Interesse oder sonstige Hinweise.</p>
          <div class="form-field form-field-full"><label>Ihre Nachricht</label><textarea name="nachricht" rows="5" placeholder="z. B. Interesse an Komplettübernahme, gewünschter Lieferzeitraum"></textarea></div>
        </div>

        <div class="form-consent">
          <input type="checkbox" id="consent" name="consent" required>
          <label for="consent">Ich habe die <button type="button" class="link-button link-inline" onclick="openModal('modal-datenschutz')">Datenschutzerklärung</button> zur Kenntnis genommen und willige in die Verarbeitung meiner Daten ein.<span class="required">*</span></label>
        </div>
        <div class="form-consent">
          <input type="checkbox" id="consent-agb" name="consent-agb" required>
          <label for="consent-agb">Ich bestätige, als Unternehmer im Sinne von § 14 BGB zu handeln, und akzeptiere die <button type="button" class="link-button link-inline" onclick="openModal('modal-agb')">Verkaufsbedingungen</button>.<span class="required">*</span></label>
        </div>

        <button type="submit" class="btn" style="width: 100%; justify-content: center; padding: 1.1rem;">Verbindliche Anfrage absenden</button>
      </form>

      <aside>
        <div class="order-summary">
          <h3>Ihre Anfrage</h3>
          ${items.map(it => {
            const p = Cart.getProduct(it.pid), v = Cart.getVariant(it.pid, it.vidx);
            return `
              <div class="order-line">
                <div>
                  <div class="order-title">${escapeHtml(p.title)}</div>
                  <div class="order-meta">${formatVariantLineHtml(p, v)}</div>
                  <div class="order-qty">${it.qty} × ${fmtEUR(v.price)} netto</div>
                </div>
                <div class="order-price">${fmtEUR(v.price * it.qty)}</div>
              </div>`;
          }).join('')}
          <div class="order-totals">
            <div class="order-totals-row"><span>Positionen</span><span>${items.length}</span></div>
            <div class="order-totals-row"><span>Stück gesamt</span><span>${Cart.count()}</span></div>
            <div class="order-totals-row" style="padding-top: 0.75rem; margin-top: 0.4rem; border-top: 1px solid var(--line);"><span>Netto-Summe</span><span>${fmtEUR(Cart.total())}</span></div>
            <div class="order-totals-row"><span>zzgl. MwSt. 19 %</span><span>${fmtEUR(calcMwst(Cart.total()))}</span></div>
            <div class="order-totals-row grand"><span>Brutto-Summe</span><span>${fmtEUR(calcBrutto(Cart.total()))}</span></div>
          </div>
          <p style="margin-top: 1rem; font-size: 0.75rem; color: var(--ink-soft); font-style: italic; line-height: 1.4;">B2B-Verkauf · Preise indikativ · Finale Konditionen im schriftlichen Angebot.</p>
        </div>
      </aside>
    </div>
  `;
}

function getInquirySubmitUrl() {
  const raw = (document.body?.dataset?.inquiryApi || 'admin/api/inquiry-submit.php').trim();
  if (/^https?:\/\//i.test(raw)) return raw;
  try {
    return new URL(raw, window.location.href).href;
  } catch {
    return raw;
  }
}

async function submitAnfrage(e) {
  e.preventDefault();
  Cart.sanitize();
  const cartItems = Cart.get();
  if (!cartItems.length) {
    alert('Ihr Warenkorb ist leer. Bitte wählen Sie zuerst Artikel aus.');
    return;
  }
  const form = e.target;
  const data = Object.fromEntries(new FormData(form));
  const submitBtn = form.querySelector('button[type="submit"]');
  const prevBtnText = submitBtn?.textContent;
  if (submitBtn) {
    submitBtn.disabled = true;
    submitBtn.textContent = 'Wird gesendet …';
  }

  const lineItems = [];
  for (const i of cartItems) {
    const p = Cart.getProduct(i.pid);
    const v = Cart.getVariant(i.pid, i.vidx);
    if (!p || !v) continue;
    const article = `${p.title} — ${formatVariantPlain(p, v)}`;
    const unitPrice = Math.round(v.price * 100) / 100;
    const lineTotal = Math.round(unitPrice * i.qty * 100) / 100;
    lineItems.push({
      article,
      qty: i.qty,
      productId: i.pid,
      unitPrice,
      lineTotal,
    });
  }
  if (!lineItems.length) {
    if (submitBtn) {
      submitBtn.disabled = false;
      submitBtn.textContent = prevBtnText || '';
    }
    alert('Keine gültigen Warenkorb-Positionen. Bitte Seite neu laden oder den Katalog erneut öffnen.');
    return;
  }

  const netto = Cart.total();
  const payload = {
    company: (data.firma || '').trim(),
    email: (data.email || '').trim(),
    phone: (data.telefon || '').trim(),
    items: lineItems,
    form: data,
    totals: {
      positions: cartItems.length,
      qtyTotal: Cart.count(),
      netto,
      mwst: calcMwst(netto),
      brutto: calcBrutto(netto),
    },
  };

  let refDisplay;
  try {
    const res = await fetch(getInquirySubmitUrl(), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify(payload),
    });
    const j = await res.json().catch(() => ({}));
    if (!res.ok) {
      throw new Error(j.error || res.statusText || 'Übermittlung fehlgeschlagen');
    }
    refDisplay = j.id != null ? `AN-${j.id}` : '';
  } catch (err) {
    if (submitBtn) {
      submitBtn.disabled = false;
      submitBtn.textContent = prevBtnText || '';
    }
    alert(err?.message || 'Die Anfrage konnte nicht gesendet werden. Bitte prüfen Sie die Netzwerkverbindung oder versuchen Sie es später erneut.');
    return;
  }

  document.getElementById('anfrage-body').innerHTML = `
    <div class="success">
      <div class="success-icon">✓</div>
      <h2 style="margin-bottom: 1rem;">Anfrage <em>erhalten</em></h2>
      <p style="font-size: 1.05rem; max-width: 480px; margin: 0 auto 1.5rem;">Vielen Dank, ${escapeHtml(data.vorname)} ${escapeHtml(data.nachname)}. Wir melden uns innerhalb von 24 Stunden unter <strong>${escapeHtml(data.email)}</strong>.</p>
      <p style="font-size: 0.92rem; color: var(--ink-soft); margin-bottom: 1.5rem;">Ihre Vorgangsnummer (intern):</p>
      <div class="success-ref">${escapeHtml(refDisplay)}</div>
      <div style="margin-top: 2.5rem;">${document.body.dataset.siteHome
        ? `<a class="btn btn-outline btn-no-arrow" href="${escapeHtml(document.body.dataset.siteHome)}">Zur Startseite</a>`
        : `<button type="button" class="btn btn-outline" onclick="closeModal('modal-anfrage'); scrollToId('hero')">Zur Startseite</button>`}</div>
    </div>
  `;
  Cart.clear();
  Cart.refresh();
}

// ============================================================
// INIT
// ============================================================
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.tab').forEach(t => {
    t.addEventListener('click', () => {
      document.querySelectorAll('.tab').forEach(x => x.classList.remove('active'));
      t.classList.add('active');
      const cat = t.dataset.cat;
      renderCatalog(cat);
      const visible = cat === 'all' ? PRODUCTS : PRODUCTS.filter(p => p.cat === cat);
      if (modalGalleryPid && !visible.some(p => p.id === modalGalleryPid)) closeProductModal();
      else if (modalGalleryPid && document.getElementById('modal-product')?.classList.contains('show')) renderProductModal(modalGalleryPid);
    });
  });

  document.querySelectorAll('.sort-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.sort-btn').forEach(x => x.classList.remove('active'));
      btn.classList.add('active');
      const cat = document.querySelector('.tab.active')?.dataset.cat || 'all';
      renderCatalog(cat);
    });
  });

  renderCatalog('all');
  Cart.refresh();
});
