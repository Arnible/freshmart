/**
 * Till / Point of Sale.
 * Barcode-first: a USB laser scanner (or typed code) hits the scan box, which
 * looks the code up as a barcode, SKU or QR payload. The camera is a fallback —
 * it uses the browser's BarcodeDetector where available and jsQR for QR labels.
 */
const PosPage = {
  cart: [],            // { product_id, sku, name, pack, price, qty, stock }
  catalogue: [],
  categories: [],
  category: '',        // '' = all departments
  search: '',
  method: 'cash',
  discount: 0,
  stream: null,
  scanTimer: null,
  lastScan: 0,
  detector: null,
  keyHandler: null,
  PARK_KEY: 'pos_parked_sales',

  async render(el) {
    this.cart = [];
    this.method = 'cash';
    this.discount = 0;
    this.category = '';
    this.search = '';

    el.innerHTML = `
      <div class="pos-grid">
        <div>
          <div class="card">
            <div class="card-head">
              <div><div class="card-title">🔦 Scan Item</div>
                <div class="card-sub">Barcode scanner, or type a barcode / SKU and press Enter</div></div>
              <button class="btn btn-secondary btn-sm" id="cam-btn">📷 Use Camera</button>
            </div>
            <form id="code-form" class="scan-bar">
              <input class="form-control scan-input" id="code-input" placeholder="Scan barcode…" autocomplete="off">
              <button class="btn btn-primary" type="submit">Add</button>
            </form>
            <div class="scan-cam" id="scan-cam" style="display:none;">
              <div class="scan-box" id="scan-box">
                <video id="scan-video" playsinline></video>
                <div class="scan-frame"></div>
              </div>
              <canvas id="scan-canvas" style="display:none;"></canvas>
            </div>
            <div id="hit"></div>
          </div>

          <div class="card">
            <div class="card-head">
              <div><div class="card-title">Departments</div>
                <div class="card-sub">Tap an item to add it to the basket</div></div>
              <input class="form-control cat-search" id="prod-search" placeholder="Search items…" autocomplete="off">
            </div>
            <div class="cat-tabs" id="cat-tabs"></div>
            <div class="quick-grid" id="quick-grid"><div class="spinner"></div></div>
          </div>
        </div>

        <div class="card till">
          <div class="card-head">
            <div class="card-title">🧺 Basket</div>
            <div class="head-actions">
              <button class="btn btn-ghost btn-sm" id="park-btn" title="Hold this basket">⏸ Hold</button>
              <button class="btn btn-ghost btn-sm" id="parked-btn" title="Resume a held basket">📋 <span id="parked-count">0</span></button>
              <button class="btn btn-ghost btn-sm" id="clear-cart" title="Empty the basket">🗑</button>
            </div>
          </div>
          <div id="cart-box"></div>

          <div class="till-totals" id="till-totals"></div>

          <label class="form-label" style="margin-top:10px;">Payment method</label>
          <div class="pay-methods" id="pay-methods">
            ${[['cash', '💵 Cash'], ['card', '💳 Card'], ['mobile_money', '📱 MoMo'], ['bank', '🏦 Bank'], ['credit', '📝 Credit']]
              .map(([m, l]) => `<button type="button" class="pay-btn ${m === 'cash' ? 'on' : ''}" data-m="${m}">${l}</button>`).join('')}
          </div>

          <div id="cash-box" class="cash-box">
            <div class="form-group" style="margin-bottom:8px;">
              <label class="form-label">Cash received</label>
              <input class="form-control cash-input" id="tendered" type="number" min="0" step="any" placeholder="0">
            </div>
            <div class="tender-quick" id="tender-quick"></div>
            <div class="change-row" id="change-row"></div>
          </div>

          <div class="form-group" id="ref-group" style="display:none;">
            <label class="form-label">Payment reference</label>
            <input class="form-control" id="pay-ref" placeholder="MoMo / bank / card transaction ID">
          </div>

          <details class="cust-details">
            <summary>Customer details <span class="muted">(optional)</span></summary>
            <div class="form-row" style="margin-top:8px;">
              <div class="form-group"><label class="form-label">Name</label>
                <input class="form-control" id="cust-name" placeholder="Walk-in"></div>
              <div class="form-group"><label class="form-label">Phone</label>
                <input class="form-control" id="cust-phone" placeholder="+256…"></div>
            </div>
          </details>

          <button class="btn btn-primary btn-lg btn-block" id="complete-btn">Complete Sale</button>
        </div>
      </div>`;

    document.getElementById('cam-btn').onclick = () => this.stream ? this.stopCamera() : this.startCamera();
    document.getElementById('code-form').onsubmit = e => {
      e.preventDefault();
      const input = document.getElementById('code-input');
      this.lookup(input.value.trim());
    };
    document.getElementById('clear-cart').onclick = () => {
      if (!this.cart.length) return;
      Modal.confirm('Empty basket', 'Remove every item from the current basket?', () => {
        this.cart = []; this.discount = 0; this.renderCart();
      }, true);
    };
    document.getElementById('park-btn').onclick = () => this.park();
    document.getElementById('parked-btn').onclick = () => this.parkedList();
    document.getElementById('complete-btn').onclick = () => this.complete();
    document.getElementById('prod-search').addEventListener('input', debounce(e => {
      this.search = e.target.value.trim().toLowerCase();
      this.renderGrid();
    }, 180));
    document.getElementById('pay-methods').querySelectorAll('.pay-btn').forEach(b => b.onclick = () => {
      this.method = b.dataset.m;
      document.querySelectorAll('.pay-btn').forEach(x => x.classList.toggle('on', x === b));
      document.getElementById('cash-box').style.display = this.method === 'cash' ? 'block' : 'none';
      document.getElementById('ref-group').style.display =
        ['mobile_money', 'bank', 'card'].includes(this.method) ? 'block' : 'none';
      this.renderTotals();
    });
    document.getElementById('tendered').addEventListener('input', () => this.renderTotals());

    // A laser scanner types very fast into whatever has focus — keep the scan
    // box focused whenever the cashier is not typing in another field.
    this.keyHandler = e => {
      const t = e.target;
      if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT')) return;
      if (e.key.length === 1 || e.key === 'Enter') document.getElementById('code-input')?.focus();
    };
    document.addEventListener('keydown', this.keyHandler);

    document.getElementById('code-input').focus();
    this.renderCart();
    this.updateParkedCount();
    await this.loadCatalogue();
  },

  // ---------- Catalogue ----------
  async loadCatalogue() {
    try {
      const [cats, prods] = await Promise.all([
        API.get('/categories?active=1'),
        API.get('/products?active=1&limit=200')
      ]);
      this.categories = cats.data;
      this.catalogue = prods.data;
      this.renderCatTabs();
      this.renderGrid();
    } catch (e) {
      document.getElementById('quick-grid').innerHTML = `<div class="empty">${Fmt.esc(e.message)}</div>`;
    }
  },

  renderCatTabs() {
    const tabs = document.getElementById('cat-tabs');
    if (!tabs) return;
    const counts = {};
    for (const p of this.catalogue) counts[p.category_id] = (counts[p.category_id] || 0) + 1;
    tabs.innerHTML = `<button class="cat-chip ${this.category === '' ? 'on' : ''}" data-c="">All (${this.catalogue.length})</button>` +
      this.categories.filter(c => counts[c.id]).map(c => `
        <button class="cat-chip ${String(this.category) === String(c.id) ? 'on' : ''}" data-c="${c.id}">
          ${Fmt.esc(c.name)} (${counts[c.id]})</button>`).join('');
    tabs.querySelectorAll('.cat-chip').forEach(b => b.onclick = () => {
      this.category = b.dataset.c;
      tabs.querySelectorAll('.cat-chip').forEach(x => x.classList.toggle('on', x === b));
      this.renderGrid();
    });
  },

  renderGrid() {
    const grid = document.getElementById('quick-grid');
    if (!grid) return;
    const list = this.catalogue.filter(p => {
      if (this.category !== '' && String(p.category_id) !== String(this.category)) return false;
      if (!this.search) return true;
      return `${p.name} ${p.brand || ''} ${p.sku} ${p.barcode || ''}`.toLowerCase().includes(this.search);
    });
    grid.innerHTML = list.map(p => `
      <button class="quick-item ${p.total_qty <= 0 ? 'out' : ''}" data-id="${p.id}">
        <div class="qn">${Fmt.esc(p.name)}</div>
        <div class="qz">${Fmt.esc(Fmt.pack(p))}${p.brand ? ' · ' + Fmt.esc(p.brand) : ''}</div>
        <div class="qp">${Fmt.currency(p.selling_price)}</div>
        <div class="qs">${p.total_qty <= 0 ? 'Out of stock' : Fmt.num(p.total_qty) + ' in stock'}</div>
      </button>`).join('') || '<div class="empty">No items match</div>';
    grid.querySelectorAll('.quick-item').forEach(b => b.onclick = () => {
      const p = this.catalogue.find(x => String(x.id) === b.dataset.id);
      if (p) this.addProduct({ id: p.id, sku: p.sku, name: p.name, pack: Fmt.pack(p), price: +p.selling_price, stock: +p.total_qty });
    });
  },

  async lookup(code) {
    if (!code) return;
    const input = document.getElementById('code-input');
    try {
      const p = await API.get(`/products/lookup?code=${encodeURIComponent(code)}`);
      this.addProduct({ id: p.id, sku: p.sku, name: p.name, pack: Fmt.pack(p), price: +p.selling_price, stock: p.available_qty });
      document.getElementById('hit').innerHTML = `
        <div class="product-hit">
          <div style="font-size:1.5rem;">✅</div>
          <div style="flex:1;">
            <b>${Fmt.esc(p.name)}</b> <span class="muted">${Fmt.esc(Fmt.pack(p))}</span>
            <div class="small muted">${Fmt.esc(p.barcode || p.sku)} · ${Fmt.num(p.available_qty)} in stock · ${Fmt.currency(p.selling_price)}</div>
          </div>
        </div>`;
      input.value = '';
    } catch (e) {
      Toast.error('Not found', e.message);
      input.select();
    }
    input.focus();
  },

  // ---------- Basket ----------
  addProduct(p) {
    if (p.stock <= 0) return Toast.error('Out of stock', `${p.name} ${p.pack} has none left on the shop floor`);
    const line = this.cart.find(c => c.product_id === p.id);
    if (line) {
      if (line.qty + 1 > line.stock) return Toast.error('Stock limit', `Only ${line.stock} left`);
      line.qty++;
    } else {
      this.cart.push({ product_id: p.id, sku: p.sku, name: p.name, pack: p.pack, price: p.price, qty: 1, stock: p.stock });
    }
    this.beep();
    this.renderCart();
  },

  setQty(productId, qty) {
    const line = this.cart.find(c => c.product_id === productId);
    if (!line) return;
    qty = Math.floor(Number(qty) || 0);
    if (qty <= 0) this.cart = this.cart.filter(c => c !== line);
    else if (qty > line.stock) { Toast.error('Stock limit', `Only ${line.stock} left`); line.qty = line.stock; }
    else line.qty = qty;
    this.renderCart();
  },

  setDiscount(v) {
    const sub = this.subtotal();
    this.discount = Math.min(Math.max(Number(v) || 0, 0), sub);
    this.renderTotals();
  },

  subtotal() { return this.cart.reduce((s, c) => s + c.qty * c.price, 0); },
  total() { return Math.max(this.subtotal() - this.discount, 0); },

  renderCart() {
    const box = document.getElementById('cart-box');
    if (!box) return;
    if (!this.cart.length) {
      box.innerHTML = '<div class="empty" style="padding:22px;"><div class="icon">🛒</div>Scan or tap an item to begin</div>';
    } else {
      box.innerHTML = `<div class="cart-list">${this.cart.map(c => `
        <div class="cart-item">
          <div style="flex:1; min-width:0;">
            <div class="cart-name">${Fmt.esc(c.name)} <span class="muted">${Fmt.esc(c.pack)}</span></div>
            <div class="small muted">${Fmt.currency(c.price)} × ${c.qty} = <b style="color:var(--text);">${Fmt.currency(c.price * c.qty)}</b></div>
          </div>
          <div class="qty-step">
            <button onclick="PosPage.setQty(${c.product_id}, ${c.qty - 1})">−</button>
            <input type="number" min="1" max="${c.stock}" value="${c.qty}" onchange="PosPage.setQty(${c.product_id}, this.value)">
            <button onclick="PosPage.setQty(${c.product_id}, ${c.qty + 1})">+</button>
          </div>
          <button class="btn btn-ghost btn-sm" title="Remove" onclick="PosPage.setQty(${c.product_id}, 0)">✕</button>
        </div>`).join('')}</div>`;
    }
    if (this.discount > this.subtotal()) this.discount = this.subtotal();
    this.renderTotals();
  },

  renderTotals() {
    const box = document.getElementById('till-totals');
    if (!box) return;
    const sub = this.subtotal(), total = this.total();
    const units = this.cart.reduce((s, c) => s + c.qty, 0);
    box.innerHTML = `
      <div class="cart-total-row"><span class="muted">${this.cart.length} line(s) · ${units} item(s)</span>
        <span>${Fmt.currency(sub)}</span></div>
      <div class="cart-total-row"><span class="muted">Discount</span>
        <input class="form-control disc-input" type="number" min="0" step="any" value="${this.discount || ''}"
               placeholder="0" onchange="PosPage.setDiscount(this.value)"></div>
      <div class="cart-total-row grand"><span>TOTAL</span><span class="cart-grand">${Fmt.currency(total)}</span></div>`;

    // Cash drawer helpers
    const quick = document.getElementById('tender-quick');
    const changeRow = document.getElementById('change-row');
    const tenderedEl = document.getElementById('tendered');
    if (quick && changeRow && tenderedEl) {
      const notes = [1000, 2000, 5000, 10000, 20000, 50000].filter(n => n >= total).slice(0, 3);
      const options = total > 0 ? [['Exact', total], ...notes.map(n => [Fmt.num(n), n])] : [];
      quick.innerHTML = options.map(([label, v]) =>
        `<button type="button" class="tender-btn" onclick="PosPage.setTendered(${v})">${label}</button>`).join('');
      const tendered = Number(tenderedEl.value) || 0;
      const change = tendered - total;
      changeRow.innerHTML = tendered > 0
        ? `<span>Change due</span><b class="${change < 0 ? 'neg' : 'pos'}">${change < 0 ? 'Short ' + Fmt.currency(-change) : Fmt.currency(change)}</b>`
        : '';
    }

    const btn = document.getElementById('complete-btn');
    if (btn) {
      btn.disabled = !this.cart.length;
      btn.textContent = this.cart.length ? `Complete Sale · ${Fmt.currency(total)}` : 'Complete Sale';
    }
  },

  setTendered(v) {
    const el = document.getElementById('tendered');
    el.value = v;
    this.renderTotals();
  },

  // ---------- Held baskets ----------
  parked() {
    try { return JSON.parse(localStorage.getItem(this.PARK_KEY) || '[]'); } catch { return []; }
  },
  savePark(list) {
    localStorage.setItem(this.PARK_KEY, JSON.stringify(list));
    this.updateParkedCount();
  },
  updateParkedCount() {
    const el = document.getElementById('parked-count');
    if (el) el.textContent = this.parked().length;
  },
  park() {
    if (!this.cart.length) return Toast.info('Nothing to hold', 'The basket is empty');
    const list = this.parked();
    list.push({ id: Date.now(), at: new Date().toISOString(), cart: this.cart, discount: this.discount });
    this.savePark(list);
    this.cart = []; this.discount = 0;
    this.renderCart();
    Toast.success('Basket held', 'Resume it from the 📋 button');
    document.getElementById('code-input').focus();
  },
  parkedList() {
    const list = this.parked();
    if (!list.length) return Toast.info('No held baskets', 'Use ⏸ Hold to park a basket');
    Modal.open('Held Baskets', `
      <div class="parked-list">
        ${list.map(p => `
          <div class="parked-row">
            <div>
              <b>${p.cart.reduce((s, c) => s + c.qty, 0)} item(s)</b> ·
              ${Fmt.currency(p.cart.reduce((s, c) => s + c.qty * c.price, 0) - (p.discount || 0))}
              <div class="small muted">${Fmt.datetime(p.at.replace('T', ' ').slice(0, 19))} · ${p.cart.map(c => Fmt.esc(c.name)).join(', ')}</div>
            </div>
            <div class="nowrap">
              <button class="btn btn-primary btn-sm" onclick="PosPage.resume(${p.id})">Resume</button>
              <button class="btn btn-ghost btn-sm" onclick="PosPage.dropParked(${p.id})">🗑</button>
            </div>
          </div>`).join('')}
      </div>`, { footHTML: '<button class="btn btn-secondary" onclick="Modal.close()">Close</button>' });
  },
  resume(id) {
    const list = this.parked();
    const found = list.find(p => p.id === id);
    if (!found) return;
    if (this.cart.length) {
      return Modal.confirm('Replace current basket?', 'The basket on screen will be held first, then the selected one resumed.', () => {
        this.park();
        this.resume(id);
      });
    }
    this.cart = found.cart;
    this.discount = found.discount || 0;
    this.savePark(list.filter(p => p.id !== id));
    Modal.close();
    this.renderCart();
  },
  dropParked(id) {
    this.savePark(this.parked().filter(p => p.id !== id));
    Modal.close();
    this.parkedList();
  },

  // ---------- Checkout ----------
  /**
   * Cash sales must record what the customer handed over. If the cashier has
   * not typed it into the till panel, ask for it here before anything is sold.
   */
  complete() {
    if (!this.cart.length) return;
    const total = this.total();
    if (this.method === 'cash') {
      const tendered = Number(document.getElementById('tendered').value) || 0;
      if (tendered < total) return this.askCash(total, tendered);
    }
    return this.finalise();
  },

  askCash(total, tendered) {
    const short = tendered > 0;
    const notes = [1000, 2000, 5000, 10000, 20000, 50000].filter(n => n > total).slice(0, 4);
    Modal.open('Cash Payment', `
      <div class="pay-dialog">
        <div class="pay-due"><span>Amount due</span><b>${Fmt.currency(total)}</b></div>
        ${short ? `<div class="field-error" style="margin-bottom:8px;">
          That is ${Fmt.currency(total - tendered)} short of the total.</div>` : ''}
        <label class="form-label">Cash received from the customer</label>
        <input class="form-control cash-input" id="ask-cash" type="number" min="0" step="any"
               value="${short ? tendered : ''}" placeholder="0" autocomplete="off">
        <div class="tender-quick" style="margin-top:10px;">
          <button type="button" class="tender-btn" data-v="${total}">Exact ${Fmt.currency(total)}</button>
          ${notes.map(n => `<button type="button" class="tender-btn" data-v="${n}">${Fmt.num(n)}</button>`).join('')}
        </div>
        <div class="keypad">
          ${[1, 2, 3, 4, 5, 6, 7, 8, 9].map(d => `<button type="button" class="key" data-k="${d}">${d}</button>`).join('')}
          <button type="button" class="key" data-k="0">0</button>
          <button type="button" class="key" data-k="00">00</button>
          <button type="button" class="key" data-k="back">⌫</button>
        </div>
        <div class="pay-change" id="ask-change"></div>
      </div>`, {
      footHTML: `<button class="btn btn-secondary" onclick="Modal.close()">Cancel</button>
                 <button class="btn btn-primary" id="ask-go" disabled>Complete Sale</button>`
    });

    const input = document.getElementById('ask-cash');
    const go = document.getElementById('ask-go');
    const refresh = () => {
      const v = Number(input.value) || 0;
      const change = v - total;
      go.disabled = v < total;
      document.getElementById('ask-change').innerHTML = v > 0
        ? `<span>${change < 0 ? 'Still needed' : 'Change to give back'}</span>
           <b class="${change < 0 ? 'neg' : 'pos'}">${Fmt.currency(Math.abs(change))}</b>`
        : '';
    };
    input.addEventListener('input', refresh);
    input.addEventListener('keydown', e => { if (e.key === 'Enter' && !go.disabled) go.click(); });
    document.querySelectorAll('.pay-dialog .tender-btn').forEach(b => b.onclick = () => {
      input.value = b.dataset.v; refresh(); input.focus();
    });
    document.querySelectorAll('.pay-dialog .key').forEach(b => b.onclick = () => {
      input.value = b.dataset.k === 'back' ? String(input.value).slice(0, -1) : String(input.value) + b.dataset.k;
      refresh(); input.focus();
    });
    go.onclick = () => {
      document.getElementById('tendered').value = input.value;
      Modal.close();
      this.renderTotals();
      this.finalise();
    };
    input.focus();
    refresh();
  },

  async finalise() {
    const tendered = this.method === 'cash' ? Number(document.getElementById('tendered').value) || 0 : 0;
    const btn = document.getElementById('complete-btn');
    btn.disabled = true; btn.textContent = 'Processing…';

    // Step 1 — the only part that can genuinely fail the sale.
    let sale;
    try {
      sale = await API.post('/sales', {
        items: this.cart.map(c => ({ product_id: c.product_id, qty: c.qty })),
        payment_method: this.method,
        discount: this.discount || 0,
        amount_tendered: this.method === 'cash' && tendered > 0 ? tendered : null,
        payment_reference: document.getElementById('pay-ref').value.trim() || null,
        customer_name: document.getElementById('cust-name').value.trim() || null,
        customer_phone: document.getElementById('cust-phone').value.trim() || null
      });
    } catch (e) {
      Toast.error('Sale failed', e.message);   // nothing was recorded — safe to retry
      btn.disabled = false;
      this.renderTotals();
      return;
    }

    // Step 2 — the sale is now recorded and paid for. A display problem here
    // must never be reported as a failure: a cashier who believes the sale
    // failed will ring the same basket again and charge the customer twice.
    this.cart = [];
    this.discount = 0;
    try {
      this.renderCart();
      ['cust-name', 'cust-phone', 'pay-ref', 'tendered'].forEach(id => { document.getElementById(id).value = ''; });
      document.getElementById('hit').innerHTML = '';
      Toast.success('Sale completed', `${sale.sale_number} — ${Fmt.currency(sale.total)}`);
      SalesPage.showReceiptModal(sale, { justSold: true });
      this.loadCatalogue(); // refresh stock counts
      document.getElementById('code-input').focus();
    } catch (e) {
      console.error('Post-sale display failed', e);
      Toast.error(`✔ Sale ${sale.sale_number} WAS completed — do not ring it again`,
        `Total ${Fmt.currency(sale.total)}${sale.change_due > 0 ? ` · give change ${Fmt.currency(sale.change_due)}` : ''}. ` +
        `The receipt could not be shown (${e.message}). Reload the page with Ctrl+F5, then reprint it from Sales History.`);
    } finally {
      btn.disabled = false;
      this.renderTotals();
    }
  },

  // ---------- Camera scanning ----------
  async startCamera() {
    const video = document.getElementById('scan-video');
    try {
      this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
    } catch (e) {
      return Toast.error('Camera unavailable', 'Allow camera access, or use the barcode scanner / type the code.');
    }
    video.srcObject = this.stream;
    await video.play();
    document.getElementById('scan-cam').style.display = 'block';
    document.getElementById('cam-btn').textContent = '⏹ Stop Camera';

    // Native barcode reading (EAN/UPC/Code-128) where the browser supports it.
    if (!this.detector && 'BarcodeDetector' in window) {
      try {
        this.detector = new window.BarcodeDetector({
          formats: ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'qr_code']
        });
      } catch { this.detector = null; }
    }

    const canvas = document.getElementById('scan-canvas');
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    this.scanTimer = setInterval(async () => {
      if (!video.videoWidth || Date.now() - this.lastScan < 1600) return;
      let code = null;
      if (this.detector) {
        try {
          const found = await this.detector.detect(video);
          if (found?.length) code = found[0].rawValue;
        } catch { /* fall through to jsQR */ }
      }
      if (!code) {
        canvas.width = video.videoWidth; canvas.height = video.videoHeight;
        ctx.drawImage(video, 0, 0);
        const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
        code = window.jsQR?.(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' })?.data;
      }
      if (code) {
        this.lastScan = Date.now();
        this.lookup(String(code).trim());
      }
    }, 250);
  },

  stopCamera() {
    clearInterval(this.scanTimer);
    this.scanTimer = null;
    this.stream?.getTracks().forEach(t => t.stop());
    this.stream = null;
    const cam = document.getElementById('scan-cam');
    if (cam) {
      cam.style.display = 'none';
      const btn = document.getElementById('cam-btn');
      if (btn) btn.textContent = '📷 Use Camera';
    }
  },

  /** Called by the router when the till is left: stop the camera and unhook keys. */
  leave() {
    this.stopCamera();
    if (this.keyHandler) {
      document.removeEventListener('keydown', this.keyHandler);
      this.keyHandler = null;
    }
  },

  beep() {
    try {
      const ctx = new (window.AudioContext || window.webkitAudioContext)();
      const o = ctx.createOscillator(), g = ctx.createGain();
      o.connect(g); g.connect(ctx.destination);
      o.frequency.value = 1200; g.gain.value = .08;
      o.start(); o.stop(ctx.currentTime + .09);
    } catch {}
  }
};
