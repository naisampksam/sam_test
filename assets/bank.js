// Bank check: read a bank statement in the browser (the file never goes to the server — only the money-in lines do).
// PDF (also password-protected: the password box appears) with pdf.js, Excel / CSV with SheetJS. The columns are found
// by their headings (Date · Particulars / Narration · Withdrawals / Debit · Deposits / Credit · Balance), so different
// banks' layouts work. window.LoomaBank.read(file, password) → {rows: [{date, time, particulars, ref, amount, balance, dir}], account, from, to}
(function () {
  var MON = { JAN: 1, FEB: 2, MAR: 3, APR: 4, MAY: 5, JUN: 6, JUL: 7, AUG: 8, SEP: 9, SEPT: 9, OCT: 10, NOV: 11, DEC: 12 };
  var RX = {
    credit: /^(deposits?|credits?|credit\s*(amount|amt\.?)|deposit\s*(amount|amt\.?)|cr\.?|cr\s*amount|money\s*in)$/i,
    debit: /^(withdrawals?|debits?|debit\s*(amount|amt\.?)|withdrawal\s*(amount|amt\.?)|dr\.?|dr\s*amount|money\s*out)$/i,
    balance: /^(balance|closing\s*balance|running\s*balance|balance\s*\(inr\)|bal\.?)$/i,
    date: /^(txn\s*|tran\s*|transaction\s*|value\s*|post(ing)?\s*)?date$/i,
    desc: /^(particulars|narration|description|remarks|details|transaction\s*(details|remarks|description))$/i,
    ref: /^(chq\.?|cheque|ref|reference|utr|chq\s*\/\s*ref\.?\s*(no\.?)?|cheque\s*(no\.?|details)|ref\s*no\.?)$/i,
    amount: /^(amount|txn\s*amount|transaction\s*amount)$/i,
    drcr: /^(dr\s*\/\s*cr|cr\s*\/\s*dr|type|tran\s*type|txn\s*type)$/i,
  };
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };
  // “01-NOV-2026”, “01-NOV-26”, “01/11/2026”, “1-11-26”, “2026-11-01”, “01 Nov 2026” → “2026-11-01”
  function isoDate(s, yearHint) {
    s = String(s || '').trim();
    var m = s.match(/^(\d{4})-(\d{1,2})-(\d{1,2})/);
    if (m) return m[1] + '-' + pad(+m[2]) + '-' + pad(+m[3]);
    m = s.match(/^(\d{1,2})[-\/. ]([A-Za-z]{3,4})[-\/. ]?(\d{2,4})?/);
    if (m && MON[m[2].toUpperCase()]) { var y = m[3] || yearHint; if (!y) return ''; y = +y < 100 ? 2000 + +y : +y; return y + '-' + pad(MON[m[2].toUpperCase()]) + '-' + pad(+m[1]); }
    m = s.match(/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2,4})/);
    if (m) { var yy = +m[3] < 100 ? 2000 + +m[3] : +m[3]; return yy + '-' + pad(+m[2]) + '-' + pad(+m[1]); }
    return '';
  }
  function num(s) { var t = String(s == null ? '' : s).replace(/[,₹\s]|INR|Rs\.?/gi, '').replace(/(cr|dr)$/i, ''); return /^-?\d+(\.\d+)?$/.test(t) ? parseFloat(t) : null; }
  var isNum = function (s) { return /^-?[\d,]+(\.\d{1,2})?(\s*(cr|dr))?$/i.test(String(s).trim()) && /\d/.test(s); };
  var isTime = function (s) { return /^\d{1,2}:\d{2}(:\d{2})?\s*(AM|PM)?$/i.test(String(s).trim()); };
  function refOf(t) { var m = String(t).match(/\b(\d{9,16})\b/); return m ? m[1] : ''; }
  function account(text) {
    var bank = /federal/i.test(text) ? 'Federal' : /state bank|\bSBI\b/i.test(text) ? 'SBI' : /hdfc/i.test(text) ? 'HDFC' : /icici/i.test(text) ? 'ICICI' : /axis/i.test(text) ? 'Axis'
      : /kotak/i.test(text) ? 'Kotak' : /canara/i.test(text) ? 'Canara' : /south indian/i.test(text) ? 'South Indian Bank' : /union bank/i.test(text) ? 'Union Bank' : /bank of baroda/i.test(text) ? 'BoB' : 'Bank';
    var m = text.match(/(account\s*(number|no\.?|#)|a\/c\s*(no\.?)?)\s*[:\-]?\s*([X\d*]{6,20})/i);
    return m ? bank + ' ••' + m[4].replace(/\D/g, '').slice(-4) : '';
  }

  // ------------------------------------------------------------------ PDF
  function loadPdfjs() {
    return new Promise(function (ok, bad) {
      if (window.pdfjsLib) return ok(window.pdfjsLib);
      var s = document.createElement('script'); s.src = window.BANK_PDFJS + 'pdf.min.js';
      s.onload = function () { window.pdfjsLib.GlobalWorkerOptions.workerSrc = window.BANK_PDFJS + 'pdf.worker.min.js'; ok(window.pdfjsLib); };
      s.onerror = function () { bad(new Error('The PDF reader could not load.')); };
      document.head.appendChild(s);
    });
  }
  function readPdf(buf, password) {
    return loadPdfjs().then(function (lib) {
      return lib.getDocument({ data: new Uint8Array(buf), password: password || undefined }).promise;
    }).then(function (doc) {
      var pages = [];
      for (var i = 1; i <= doc.numPages; i++) pages.push(doc.getPage(i).then(function (pg) { return pg.getTextContent().then(function (tc) {
        return tc.items.filter(function (it) { return it.str.trim(); }).map(function (it) { return { s: it.str.trim(), x: it.transform[4], y: it.transform[5], w: it.width || 0, p: pg.pageNumber }; });
      }); }));
      return Promise.all(pages);
    }).then(function (pages) { return parsePdfItems(pages); }, function (e) {
      if (e && e.name === 'PasswordException') { var er = new Error(e.code === 2 ? 'Wrong password — try again.' : 'This PDF has a password. Type it and tap Read again.'); er.password = true; throw er; }
      throw e;
    });
  }
  function parsePdfItems(pages) {
    var all = [].concat.apply([], pages), text = all.map(function (i) { return i.s; }).join(' ');
    var head = null, rows = [];
    pages.forEach(function (items) {
      // headings on this page (else the last page's)
      var h = {}; items.forEach(function (it) { ['credit', 'debit', 'balance', 'date'].forEach(function (k) { if (RX[k].test(it.s) && (!h[k] || (k === 'date' && it.x < h[k].x))) h[k] = { x: it.x + it.w / 2, y: it.y, l: it.x }; }); });
      if (h.credit && h.date) head = h;
      if (!head) return;
      var topY = h.credit ? h.credit.y : Infinity;
      var anchors = items.filter(function (it) { return it.y < topY - 2 && Math.abs(it.x - head.date.l) < 30 && /^\d{1,2}[-\/. ]([A-Za-z]{3,4}|\d{1,2})[-\/. ]?(\d{2,4})?$/.test(it.s); })
        .sort(function (a, b) { return b.y - a.y; });
      // one anchor per line (a value-date column next to the date counts once)
      anchors = anchors.filter(function (a, i) { return !i || Math.abs(anchors[i - 1].y - a.y) > 2; });
      // the last line on a page ends one line-gap down (not into totals / footer text)
      var gaps = anchors.slice(1).map(function (b, i) { return anchors[i].y - b.y; }).sort(function (p, q) { return p - q; });
      var gap = gaps.length ? gaps[Math.floor(gaps.length / 2)] : 24;
      anchors.forEach(function (a, i) {
        var next = anchors[i + 1], low = next ? next.y + 1 : a.y - gap * 0.85;
        var block = items.filter(function (it) { return it.y <= a.y + 3 && it.y > low; });
        var r = { credit: null, debit: null, balance: null, parts: [], time: '', year: '' };
        block.forEach(function (it) {
          var cx = it.x + it.w / 2;
          if (isNum(it.s) && it !== a) {
            var best = null, bd = 1e9; ['credit', 'debit', 'balance'].forEach(function (k) { if (head[k]) { var d = Math.abs(head[k].x - cx); if (d < bd) { bd = d; best = k; } } });
            if (best && bd < 45 && r[best] === null) { r[best] = num(it.s); return; }
          }
          if (it === a) return;
          if (/^\d{4}$/.test(it.s) && Math.abs(it.x - a.x) < 30) { r.year = it.s; return; }
          if (isTime(it.s)) { r.time = it.s; return; }
          if (/^(C|D|CR|DR)$/i.test(it.s) || /^(grand\s*)?total|^closing balance|^opening balance/i.test(it.s)) return;
          if (isoDate(it.s) && Math.abs(it.y - a.y) < 3) { r.vdate = isoDate(it.s); return; } // value date column
          r.parts.push(it);
        });
        var date = isoDate(a.s.replace(/[-\/. ]$/, '') + (r.year ? '-' + r.year : ''), r.year) || r.vdate || '';
        r.parts.sort(function (p, q) { return Math.abs(p.y - q.y) > 3 ? q.y - p.y : p.x - q.x; });
        var part = r.parts.map(function (p) { return p.s; }).join(' ').replace(/\s+/g, ' ').trim();
        if (date && (r.credit || r.debit)) rows.push({ date: date, time: r.time, particulars: part, ref: refOf(part), amount: r.credit || r.debit, dir: r.credit ? 'C' : 'D', balance: r.balance });
      });
    });
    if (!head) throw new Error('Could not find the columns (Date, Deposits / Credit) in this PDF.');
    return finish(rows, account(text));
  }

  // ------------------------------------------------------------------ Excel / CSV
  function loadXlsx() {
    return new Promise(function (ok, bad) {
      if (window.XLSX) return ok(window.XLSX);
      var s = document.createElement('script'); s.src = window.BANK_XLSX; s.onload = function () { ok(window.XLSX); }; s.onerror = function () { bad(new Error('The Excel reader could not load.')); };
      document.head.appendChild(s);
    });
  }
  function readSheet(buf, password, csv) {
    return loadXlsx().then(function (X) {
      var wb;
      // CSV: keep the text as it is (the reader would take 03-12-2026 as 12 March, US style; Indian banks write day first)
      try { wb = X.read(buf, csv ? { type: 'array', raw: true } : { type: 'array', cellDates: true, password: password || undefined }); }
      catch (e) { var er = new Error(/password|encrypt/i.test(e.message) ? 'This Excel file has a password. Type it and tap Read again.' : 'Could not read this file: ' + e.message); er.password = /password|encrypt/i.test(e.message); throw er; }
      var rows = [], acct = '';
      wb.SheetNames.forEach(function (n) {
        var data = X.utils.sheet_to_json(wb.Sheets[n], { header: 1, raw: true, defval: '' });
        acct = acct || account(data.slice(0, 30).map(function (r) { return r.join(' '); }).join(' '));
        var hi = -1, col = {};
        for (var i = 0; i < Math.min(data.length, 60) && hi < 0; i++) {
          var c = {}; data[i].forEach(function (v, j) { var s = String(v).trim(); Object.keys(RX).forEach(function (k) { if (c[k] === undefined && RX[k].test(s)) c[k] = j; }); });
          if (c.date !== undefined && (c.credit !== undefined || c.amount !== undefined)) { hi = i; col = c; }
        }
        if (hi < 0) return;
        data.slice(hi + 1).forEach(function (r) {
          var d = r[col.date], date = d instanceof Date ? d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate())
            : typeof d === 'number' && d > 20000 && d < 80000 ? (function () { var t = new Date(Math.round((d - 25569) * 864e5)); return t.getUTCFullYear() + '-' + pad(t.getUTCMonth() + 1) + '-' + pad(t.getUTCDate()); })() : isoDate(d);
          if (!date) return;
          var cr = col.credit !== undefined ? num(r[col.credit]) : null, dr = col.debit !== undefined ? num(r[col.debit]) : null;
          if (col.credit === undefined && col.amount !== undefined) { var a = num(r[col.amount]), t = col.drcr !== undefined ? String(r[col.drcr]) : String(r[col.amount]); if (/cr|c\b/i.test(t)) cr = a; else dr = a; }
          var part = String(col.desc !== undefined ? r[col.desc] : '').replace(/\s+/g, ' ').trim();
          var ref = col.ref !== undefined ? String(r[col.ref]).trim() : '';
          if (cr || dr) rows.push({ date: date, time: '', particulars: part, ref: ref || refOf(part), amount: cr || dr, dir: cr ? 'C' : 'D', balance: col.balance !== undefined ? num(r[col.balance]) : null });
        });
      });
      if (!rows.length) throw new Error('Could not find the columns (Date, Credit / Deposit) in this file.');
      return finish(rows, acct);
    });
  }

  function finish(rows, acct) {
    var dates = rows.map(function (r) { return r.date; }).sort();
    return { rows: rows, account: acct, from: dates[0] || '', to: dates[dates.length - 1] || '' };
  }
  window.LoomaBank = {
    read: function (file, password) {
      return file.arrayBuffer().then(function (buf) {
        return /\.pdf$/i.test(file.name) || file.type === 'application/pdf' ? readPdf(buf, password) : readSheet(buf, password, /\.(csv|txt)$/i.test(file.name));
      });
    },
    _isoDate: isoDate,
  };
})();
