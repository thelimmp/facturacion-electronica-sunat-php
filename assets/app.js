(() => {
  const $ = (id) => document.getElementById(id);
  const esc = (s) => {
    const d = document.createElement('div');
    d.textContent = String(s ?? '');
    return d.innerHTML;
  };

  let sendMode = 'simulado';
  let historyCache = [];
  let currentTotal = 0;

  function amountToWordsEs(amount, currency) {
    const units = ['', 'UN', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE',
      'DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISEIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE'];
    const tens = ['', '', 'VEINTE', 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];
    const hundreds = ['', 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS',
      'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS'];
    const conv = (n) => {
      if (n < 20) return units[n];
      if (n < 30) return n === 20 ? 'VEINTE' : 'VEINTI' + units[n - 20];
      if (n < 100) return n % 10 === 0 ? tens[Math.floor(n / 10)] : `${tens[Math.floor(n / 10)]} Y ${units[n % 10]}`;
      if (n === 100) return 'CIEN';
      if (n < 1000) return n % 100 === 0 ? hundreds[Math.floor(n / 100)] : `${hundreds[Math.floor(n / 100)]} ${conv(n % 100)}`;
      if (n < 1000000) {
        const th = Math.floor(n / 1000);
        const rem = n % 1000;
        const head = th === 1 ? 'MIL' : `${conv(th)} MIL`;
        return rem === 0 ? head : `${head} ${conv(rem)}`;
      }
      return String(n);
    };
    const [intStr, decStr] = Math.abs(amount).toFixed(2).split('.');
    const intVal = parseInt(intStr, 10) || 0;
    const label = currency === 'USD' ? 'DÓLARES AMERICANOS' : 'SOLES';
    return `SON: ${intVal === 0 ? 'CERO' : conv(intVal)} CON ${decStr}/100 ${label}`;
  }

  function updateModeBanner() {
    const banner = $('modeBanner');
    if (sendMode === 'beta') {
      banner.className = 'mode-banner beta';
      banner.innerHTML = '<strong>SUNAT Beta en vivo:</strong> envía el ZIP por SOAP <code>sendBill</code> a <code>e-beta.sunat.gob.pe</code> usando credenciales públicas <code>MODDATOS</code>.';
    } else {
      banner.className = 'mode-banner';
      banner.innerHTML = '<strong>Simulador Local activo:</strong> firma el XML UBL 2.1 con tu certificado real RSA y genera un CDR válido sin depender de internet.';
    }
  }

  function updateDocHints() {
    const isFactura = $('tipoDoc').value === '01';
    $('tipoHint').textContent = isFactura
      ? 'Factura (01): requiere RUC de 11 dígitos y serie que empiece con F (ej. F001).'
      : 'Boleta (03): permite DNI de 8 dígitos (o RUC/CE) y serie que empiece con B (ej. B001).';

    const cliTipo = $('cliTipo').value;
    const docVal = $('cliDoc').value.trim();
    const hint = $('cliDocHint');
    if (cliTipo === '6') {
      const ok = /^\d{11}$/.test(docVal);
      hint.className = `field-hint ${ok ? 'ok' : 'warn'}`;
      hint.textContent = ok ? '✓ RUC válido (11 dígitos)' : `RUC: requiere 11 dígitos (llevas ${docVal.length})`;
    } else if (cliTipo === '1') {
      const ok = /^\d{8}$/.test(docVal);
      hint.className = `field-hint ${ok ? 'ok' : 'warn'}`;
      hint.textContent = ok ? '✓ DNI válido (8 dígitos)' : `DNI: requiere 8 dígitos (llevas ${docVal.length})`;
    } else {
      hint.className = 'field-hint';
      hint.textContent = cliTipo === '0' ? 'Opcional para boletas menores' : 'Ingresa el documento del cliente';
    }
  }

  function switchView(viewName) {
    document.querySelectorAll('.nav-btn').forEach((b) => b.classList.toggle('active', b.dataset.view === viewName));
    $('view-emitir').hidden = viewName !== 'emitir';
    $('view-historial').hidden = viewName !== 'historial';
    if (viewName === 'historial') loadHistory();
  }

  const toastEl = $('toast');
  let toastTimer = null;
  function showToast(msg, type = 'ok') {
    toastEl.textContent = msg;
    toastEl.className = `toast show ${type}`;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toastEl.className = 'toast'; }, 3000);
  }

  function currencySymbol() {
    return $('moneda').value === 'USD' ? 'US$' : 'S/';
  }

  function setPipeline(state) {
    document.querySelectorAll('#pipelineSteps li').forEach((li) => {
      li.className = state[li.dataset.step] || '';
    });
  }

  function addItemRow(defaults = {}) {
    const row = document.createElement('div');
    row.className = 'item-row';
    row.innerHTML = `
      <label>Código<input type="text" class="i-cod" value="${esc(defaults.codigo || 'P001')}" required></label>
      <label>Descripción<input type="text" class="i-desc" value="${esc(defaults.descripcion || '')}" placeholder="Ej. Desarrollo de software" required></label>
      <label>Cant.<input type="number" class="i-cant" min="0.01" step="0.01" value="${esc(defaults.cantidad || 1)}" required></label>
      <label>P. Unit.<input type="number" class="i-precio" min="0" step="0.01" value="${esc(defaults.precio ?? 118)}" required></label>
      <label>Afectación
        <select class="i-igv">
          <option value="10" ${defaults.tipo_igv === '20' || defaults.tipo_igv === '30' ? '' : 'selected'}>Gravado (18%)</option>
          <option value="20" ${defaults.tipo_igv === '20' ? 'selected' : ''}>Exonerado</option>
          <option value="30" ${defaults.tipo_igv === '30' ? 'selected' : ''}>Inafecto</option>
        </select>
      </label>
      <div class="line-total"><span>Importe</span><strong class="i-line">S/ 0.00</strong></div>
      <button type="button" class="btn-danger btn-sm i-del" title="Quitar ítem">×</button>
    `;
    row.querySelector('.i-del').addEventListener('click', () => {
      if ($('itemsList').children.length > 1) {
        row.remove();
        recalc();
      } else {
        showToast('Debe haber al menos 1 ítem', 'err');
      }
    });
    row.querySelectorAll('input, select').forEach((el) => el.addEventListener('input', recalc));
    $('itemsList').appendChild(row);
    recalc();
  }

  function addCuotaRow(monto = '', fecha = '') {
    const row = document.createElement('div');
    row.className = 'cuota-row';
    const d = fecha || new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10);
    row.innerHTML = `
      <label>Monto cuota<input type="number" class="c-monto" step="0.01" min="0.01" value="${esc(monto)}"></label>
      <label>Vencimiento<input type="date" class="c-fecha" value="${esc(d)}"></label>
      <button type="button" class="btn-danger btn-sm c-del">×</button>
    `;
    row.querySelector('.c-del').addEventListener('click', () => { row.remove(); recalc(); });
    row.querySelectorAll('input').forEach((el) => el.addEventListener('input', recalc));
    $('cuotasList').appendChild(row);
    recalc();
  }

  function recalc() {
    let grav = 0; let exo = 0; let ina = 0; let igv = 0;
    const sym = currencySymbol();
    const counts = { grav: 0, exo: 0, ina: 0 };
    document.querySelectorAll('#itemsList .item-row').forEach((row) => {
      const qty = parseFloat(row.querySelector('.i-cant').value) || 0;
      const price = parseFloat(row.querySelector('.i-precio').value) || 0;
      const tipo = row.querySelector('.i-igv').value;
      const lineTotal = Math.round(qty * price * 100) / 100;
      const lineEl = row.querySelector('.i-line');
      if (lineEl) lineEl.textContent = `${sym} ${lineTotal.toFixed(2)}`;
      if (tipo === '10') {
        const base = Math.round((lineTotal / 1.18) * 100) / 100;
        const tax = Math.round((lineTotal - base) * 100) / 100;
        grav += base;
        igv += tax;
        counts.grav += 1;
      } else if (tipo === '20') {
        exo += lineTotal;
        counts.exo += 1;
      } else {
        ina += lineTotal;
        counts.ina += 1;
      }
    });
    const total = Math.round((grav + exo + ina + igv) * 100) / 100;
    currentTotal = total;
    $('sumGrav').textContent = `${sym} ${grav.toFixed(2)}`;
    $('sumExo').textContent = `${sym} ${exo.toFixed(2)}`;
    $('sumIna').textContent = `${sym} ${ina.toFixed(2)}`;
    $('sumIgv').textContent = `${sym} ${igv.toFixed(2)}`;
    $('sumTotal').textContent = `${sym} ${total.toFixed(2)}`;
    $('sumWords').textContent = amountToWordsEs(total, $('moneda').value);

    const chips = [];
    if (counts.grav) chips.push(`<span class="sum-chip">${counts.grav} Gravado</span>`);
    if (counts.exo) chips.push(`<span class="sum-chip">${counts.exo} Exonerado</span>`);
    if (counts.ina) chips.push(`<span class="sum-chip">${counts.ina} Inafecto</span>`);
    $('sumBreakdown').innerHTML = chips.join('');

    if (!$('creditoPanel').hidden) {
      let cSum = 0;
      document.querySelectorAll('#cuotasList .c-monto').forEach((i) => { cSum += parseFloat(i.value) || 0; });
      const diff = Math.abs(cSum - total);
      $('cuotasHint').textContent = diff <= 0.02
        ? `✓ Cuotas cuadran: ${sym} ${cSum.toFixed(2)} / ${sym} ${total.toFixed(2)}`
        : `⚠ Suma cuotas: ${sym} ${cSum.toFixed(2)} — debe coincidir con ${sym} ${total.toFixed(2)}`;
    }
  }

  async function refreshCorrelativo() {
    const tipo = $('tipoDoc').value;
    const serie = $('serie').value.trim().toUpperCase();
    if (!/^[FB][A-Z0-9]{3}$/.test(serie)) return;
    try {
      const res = await fetch(`api/correlativo.php?tipo=${encodeURIComponent(tipo)}&serie=${encodeURIComponent(serie)}`);
      const json = await res.json();
      if (json.success) $('correlativo').value = json.siguiente;
    } catch {
      // ignore
    }
  }

  async function loadHealth() {
    try {
      const res = await fetch('api/health.php');
      const json = await res.json();
      $('healthPill').textContent = json.success ? `PHP ${json.php_version} · OK` : 'Extensión faltante';
      $('healthPill').className = `status-pill ${json.success ? 'ok' : 'err'}`;
      if (json.emisor) {
        $('emisorLabel').textContent = `RUC ${json.emisor.ruc} · ${json.emisor.razon_social} · UBL 2.1`;
      }
      if (json.default_mode) {
        sendMode = json.default_mode;
        document.querySelectorAll('.mode-btn').forEach((b) => b.classList.toggle('active', b.dataset.mode === sendMode));
        updateModeBanner();
      }
    } catch {
      $('healthPill').textContent = 'API sin conexión';
      $('healthPill').className = 'status-pill err';
    }
  }

  function renderHistory() {
    const q = $('searchHist').value.trim().toLowerCase();
    const fTipo = $('filterTipo').value;
    const fEstado = $('filterEstado').value;
    const filtered = historyCache.filter((row) => {
      if (fTipo !== 'all' && row.tipo_documento !== fTipo) return false;
      if (fEstado !== 'all' && row.estado_sunat !== fEstado) return false;
      if (q) {
        const hay = `${row.archivo} ${row.cliente_nombre} ${row.cliente_doc}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    if (!filtered.length) {
      const msg = historyCache.length === 0
        ? '<div>Aún no emitiste comprobantes.</div><button type="button" class="btn-primary btn-sm" id="goEmitBtn" style="margin-top:0.65rem">Emitir mi primer comprobante</button>'
        : 'Sin resultados para los filtros seleccionados.';
      $('histBody').innerHTML = `<tr><td colspan="6" class="muted" style="text-align:center;padding:1.8rem">${msg}</td></tr>`;
      const goBtn = $('goEmitBtn');
      if (goBtn) goBtn.addEventListener('click', () => switchView('emitir'));
      return;
    }

    $('histBody').innerHTML = filtered.map((r) => {
      const sym = r.moneda === 'USD' ? 'US$' : 'S/';
      const docLabel = r.tipo_documento === '01' ? 'Factura' : 'Boleta';
      const badgeCls = r.estado_sunat === 'Aceptado' ? 'ok' : r.estado_sunat === 'Rechazado' ? 'err' : 'pend';
      return `
        <tr>
          <td><strong>${esc(r.serie)}-${esc(String(r.correlativo).padStart(6, '0'))}</strong><div class="tiny muted">${docLabel}</div></td>
          <td>${esc(r.fecha_emision)}</td>
          <td>${esc(r.cliente_nombre)}<div class="tiny muted">${esc(r.cliente_doc)}</div></td>
          <td class="right"><strong>${sym} ${esc(r.total)}</strong></td>
          <td><span class="badge ${badgeCls}">${esc(r.estado_sunat)}</span></td>
          <td class="right">
            <div class="btn-group" style="justify-content:flex-end">
              <a class="btn-ghost btn-sm btn-link" href="${esc(r.rutas.a4)}" target="_blank">A4 / QR</a>
              <a class="btn-ghost btn-sm btn-link" href="${esc(r.rutas.ticket)}" target="_blank">Ticket</a>
              <a class="btn-ghost btn-sm btn-link" href="${esc(r.rutas.xml)}">XML</a>
              ${r.rutas.cdr_xml ? `<a class="btn-ghost btn-sm btn-link" href="${esc(r.rutas.cdr_xml)}">CDR</a>` : ''}
            </div>
          </td>
        </tr>`;
    }).join('');
  }

  async function loadHistory() {
    try {
      const res = await fetch('api/historial.php');
      const json = await res.json();
      if (json.success) {
        historyCache = json.data || [];
        $('navHistCount').textContent = json.kpis.total_emitidos;
        $('kpiTotal').textContent = json.kpis.total_emitidos;
        $('kpiAceptados').textContent = json.kpis.aceptados;
        $('kpiTipos').textContent = `${json.kpis.facturas} / ${json.kpis.boletas}`;
        $('kpiPen').textContent = `S/ ${Number(json.kpis.monto_pen).toFixed(2)}`;
        $('kpiUsd').textContent = `US$ ${Number(json.kpis.monto_usd).toFixed(2)}`;
        renderHistory();
      }
    } catch {
      showToast('No se pudo cargar el historial', 'err');
    }
  }

  // Tema
  const savedTheme = localStorage.getItem('sunat_cpe_theme') || 'dark';
  document.documentElement.setAttribute('data-theme', savedTheme);
  $('themeBtn').textContent = savedTheme === 'dark' ? 'Modo claro' : 'Modo oscuro';
  $('themeBtn').addEventListener('click', () => {
    const next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', next);
    localStorage.setItem('sunat_cpe_theme', next);
    $('themeBtn').textContent = next === 'dark' ? 'Modo claro' : 'Modo oscuro';
  });

  // Navegación
  document.querySelectorAll('.nav-btn').forEach((btn) => {
    btn.addEventListener('click', () => switchView(btn.dataset.view));
  });

  // Modo envío
  document.querySelectorAll('.mode-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      sendMode = btn.dataset.mode;
      document.querySelectorAll('.mode-btn').forEach((b) => b.classList.toggle('active', b === btn));
      updateModeBanner();
    });
  });

  // Ejemplos rápidos (1 clic)
  function applyPreset(name) {
    $('itemsList').innerHTML = '';
    $('cuotasList').innerHTML = '';
    if (name === 'boleta_dni') {
      $('tipoDoc').value = '03';
      $('serie').value = 'B001';
      $('moneda').value = 'PEN';
      $('formaPago').value = 'Contado';
      $('cliTipo').value = '1';
      $('cliDoc').value = '72345678';
      $('cliRazon').value = 'MARIA LOPEZ QUISPE';
      $('cliDir').value = 'JR. MOQUEGUA 220 - PUNO';
      addItemRow({ codigo: 'P101', descripcion: 'Mouse inalámbrico ergonómico', cantidad: 1, precio: 45, tipo_igv: '10' });
      addItemRow({ codigo: 'P102', descripcion: 'Teclado mecánico compacto', cantidad: 1, precio: 120, tipo_igv: '10' });
    } else if (name === 'factura_credito') {
      $('tipoDoc').value = '01';
      $('serie').value = 'F001';
      $('moneda').value = 'USD';
      $('formaPago').value = 'Credito';
      $('cliTipo').value = '6';
      $('cliDoc').value = '20609876543';
      $('cliRazon').value = 'TECH SOLUTIONS PERU S.A.C.';
      $('cliDir').value = 'AV. JAVIER PRADO 1200 - LIMA';
      addItemRow({ codigo: 'S200', descripcion: 'Implementación sistema web y nube', cantidad: 1, precio: 236, tipo_igv: '10' });
      const d1 = new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10);
      const d2 = new Date(Date.now() + 60 * 86400000).toISOString().slice(0, 10);
      addCuotaRow('118.00', d1);
      addCuotaRow('118.00', d2);
    } else {
      $('tipoDoc').value = '01';
      $('serie').value = 'F001';
      $('moneda').value = 'PEN';
      $('formaPago').value = 'Contado';
      $('cliTipo').value = '6';
      $('cliDoc').value = '20601234567';
      $('cliRazon').value = 'INVERSIONES ALTIPLANO S.A.C.';
      $('cliDir').value = 'JR. LIMA 450 - PUNO';
      addItemRow({ codigo: 'SERV01', descripcion: 'Servicio de desarrollo de software web', cantidad: 1, precio: 118, tipo_igv: '10' });
      addItemRow({ codigo: 'LIB01', descripcion: 'Manual técnico (Exonerado)', cantidad: 1, precio: 50, tipo_igv: '20' });
    }
    updateCreditoVisibility();
    updateDocHints();
    refreshCorrelativo();
    showToast('Ejemplo cargado — listo para emitir', 'ok');
  }
  document.querySelectorAll('[data-preset]').forEach((btn) => {
    btn.addEventListener('click', () => applyPreset(btn.dataset.preset));
  });

  // Auto-dividir en 2 cuotas exactas
  $('splitCuotasBtn').addEventListener('click', () => {
    if (currentTotal <= 0) return;
    $('cuotasList').innerHTML = '';
    const half = Math.floor((currentTotal / 2) * 100) / 100;
    const rest = Math.round((currentTotal - half) * 100) / 100;
    const d1 = new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10);
    const d2 = new Date(Date.now() + 60 * 86400000).toISOString().slice(0, 10);
    addCuotaRow(half.toFixed(2), d1);
    addCuotaRow(rest.toFixed(2), d2);
    showToast('Total dividido en 2 cuotas exactas', 'ok');
  });

  // Sincronización tipo / serie / crédito
  $('tipoDoc').addEventListener('change', () => {
    const isFactura = $('tipoDoc').value === '01';
    $('serie').value = isFactura ? 'F001' : 'B001';
    $('cliTipo').value = isFactura ? '6' : '1';
    $('cliDoc').value = isFactura ? '20601234567' : '72345678';
    if (!isFactura && $('formaPago').value === 'Credito') {
      $('formaPago').value = 'Contado';
    }
    updateCreditoVisibility();
    updateDocHints();
    refreshCorrelativo();
  });
  $('cliTipo').addEventListener('change', updateDocHints);
  $('cliDoc').addEventListener('input', updateDocHints);
  $('serie').addEventListener('blur', refreshCorrelativo);
  $('moneda').addEventListener('change', recalc);

  function updateCreditoVisibility() {
    const show = $('tipoDoc').value === '01' && $('formaPago').value === 'Credito';
    $('creditoPanel').hidden = !show;
    if (show && $('cuotasList').children.length === 0) addCuotaRow();
    recalc();
  }
  $('formaPago').addEventListener('change', updateCreditoVisibility);
  $('addCuotaBtn').addEventListener('click', () => addCuotaRow());
  $('addItemBtn').addEventListener('click', () => addItemRow({ codigo: `P00${$('itemsList').children.length + 1}`, precio: 50 }));

  $('searchHist').addEventListener('input', renderHistory);
  $('filterTipo').addEventListener('change', renderHistory);
  $('filterEstado').addEventListener('change', renderHistory);
  $('refreshHistBtn').addEventListener('click', loadHistory);

  // Envío del formulario
  $('invoiceForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const items = Array.from(document.querySelectorAll('#itemsList .item-row')).map((row) => ({
      codigo: row.querySelector('.i-cod').value.trim(),
      descripcion: row.querySelector('.i-desc').value.trim(),
      unidad: 'NIU',
      cantidad: parseFloat(row.querySelector('.i-cant').value) || 0,
      precio: parseFloat(row.querySelector('.i-precio').value) || 0,
      tipo_igv: row.querySelector('.i-igv').value,
    }));
    const cuotas = Array.from(document.querySelectorAll('#cuotasList .cuota-row')).map((row) => ({
      monto: parseFloat(row.querySelector('.c-monto').value) || 0,
      fecha: row.querySelector('.c-fecha').value,
    }));

    const payload = {
      modo_envio: sendMode,
      comprobante_tipo: $('tipoDoc').value,
      comprobante_serie: $('serie').value.trim().toUpperCase(),
      comprobante_correlativo: $('correlativo').value,
      comprobante_fecha: $('fecha').value,
      comprobante_moneda: $('moneda').value,
      comprobante_forma_pago: $('formaPago').value,
      cliente_tipodoc: $('cliTipo').value,
      cliente_nrodoc: $('cliDoc').value.trim(),
      cliente_razon: $('cliRazon').value.trim(),
      cliente_direccion: $('cliDir').value.trim(),
      items,
      cuotas,
    };

    const btn = $('emitBtn');
    btn.disabled = true;
    btn.textContent = 'Generando XML, firmando y enviando...';
    $('resultBox').hidden = true;
    setPipeline({});

    try {
      const res = await fetch('api/procesar.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      const json = await res.json();
      const box = $('resultBox');
      box.hidden = false;

      if (json.success) {
        setPipeline({ xml: 'done', sign: 'done', zip: 'done', cdr: 'done' });
        box.className = 'result-box ok';
        box.innerHTML = `
          <strong>${esc(json.descripcion || 'Comprobante aceptado')}</strong>
          <div class="tiny muted">${esc(json.nombreXML)} · Modo: ${esc(json.modo)}</div>
          <div class="tiny"><strong>DigestValue (Hash):</strong></div>
          <div class="hash-code">${esc(json.hash_cpe || '')}</div>
          <div class="btn-group">
            <a class="btn-primary btn-sm btn-link" href="${esc(json.rutas.a4)}" target="_blank">Imprimir A4 + QR</a>
            <a class="btn-ghost btn-sm btn-link" href="${esc(json.rutas.ticket)}" target="_blank">Ticket 80mm</a>
            <a class="btn-ghost btn-sm btn-link" href="${esc(json.rutas.xml)}">XML</a>
            ${json.rutas.cdr_xml ? `<a class="btn-ghost btn-sm btn-link" href="${esc(json.rutas.cdr_xml)}">CDR</a>` : ''}
          </div>
        `;
        showToast('Comprobante emitido correctamente', 'ok');
        refreshCorrelativo();
        loadHistory();
      } else {
        setPipeline({ xml: json.hash_cpe ? 'done' : 'fail', sign: json.hash_cpe ? 'done' : 'fail', zip: json.hash_cpe ? 'done' : '', cdr: 'fail' });
        box.className = 'result-box err';
        box.innerHTML = `
          <strong>${esc(json.message || json.mensaje_error || 'Error al emitir comprobante')}</strong>
          ${json.nota ? `<div class="tiny muted">${esc(json.nota)}</div>` : ''}
        `;
        showToast('No se pudo emitir el comprobante', 'err');
      }
    } catch (err) {
      showToast('Error de red: ' + err.message, 'err');
    } finally {
      btn.disabled = false;
      btn.textContent = 'Firmar y emitir comprobante electrónico';
    }
  });

  // Inicializar
  $('fecha').value = new Date().toISOString().slice(0, 10);
  addItemRow({ codigo: 'SERV01', descripcion: 'Servicio de desarrollo de software web', cantidad: 1, precio: 118.0, tipo_igv: '10' });
  addItemRow({ codigo: 'LIB01', descripcion: 'Manual técnico (Exonerado)', cantidad: 1, precio: 50.0, tipo_igv: '20' });
  updateModeBanner();
  updateDocHints();
  loadHealth();
  refreshCorrelativo();
  loadHistory();
})();
