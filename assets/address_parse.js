// Reads a pasted address (a customer's WhatsApp message, or a whole address in one go) into its parts:
// name, phone, pincode, email, address, courier. Used by the order form and the shipping label.
(function () {
  // Labels customers fill in ("*Name*: …", "Mobile Number: …"); size and colour are not used here.
  var LABELS = [['name', /^(full\s*name|customer\s*name|name)$/], ['address', /^(address|addr|delivery address|shipping address|house|street)$/],
    ['landmark', /^(land\s*mark|landmark|near)$/], ['pincode', /^(pin\s*code|pincode|pin|postal\s*code|zip)$/],
    ['phone', /^(mobile|mob|phone|ph|contact|whatsapp|mobile\s*(no\.?|number)|phone\s*(no\.?|number)|contact\s*(no\.?|number)|whatsapp\s*(no\.?|number)|number)$/],
    ['email', /^(e-?mail|mail|email\s*id)$/], ['city', /^(city|town|place|post|district|dist)$/], ['state', /^state$/],
    ['courier', /^(courier|courier\s*partner|delivery\s*partner|shipping)$/], ['skip', /^(size|sizes|colou?r|colou?rs|qty|quantity)$/]];
  function labelOf(s) {
    var k = s.trim().toLowerCase().replace(/\s+/g, ' ');
    for (var i = 0; i < LABELS.length; i++) if (LABELS[i][1].test(k)) return LABELS[i][0];
    return null;
  }
  function parseDetails(text) {
    var out = {}, f = {}, free = [], key = null;
    text.replace(/\r/g, '').replace(/[*_~]/g, '').split('\n').forEach(function (line) {
      var m = line.match(/^\s*([A-Za-z][A-Za-z .]{0,24}?)\s*[:\-–]\s*(.*)$/), k = m && labelOf(m[1]);
      if (k) { key = k; f[k] = (f[k] ? f[k] + ', ' : '') + m[2].trim(); return; }
      var v = line.trim();
      if (!v || /please fill|fill the details|details below/i.test(v)) return;
      if (['address', 'landmark', 'city', 'state', 'courier'].indexOf(key) >= 0) f[key] = (f[key] ? f[key] + ', ' : '') + v; // address over several lines
      else if (key !== 'skip') free.push(v); // a line with no label after the name / phone: part of the address
    });
    var tidy = function (v) { return (v || '').replace(/^[\s,.;:-]+|[\s,.;:-]+$/g, '').replace(/\s*,\s*(,\s*)+/g, ', ').replace(/\s{2,}/g, ' '); };
    var all = text.replace(/[*_~]/g, '');
    var ph = (f.phone || '').match(/(?:\+?91[\s-]*)?0?([6-9](?:[\s-]?\d){9})(?!\d)/) || (!f.phone && all.match(/(?:\+?91[\s-]*)?0?([6-9](?:[\s-]?\d){9})(?!\d)/));
    if (ph) out.phone = ph[1].replace(/\D/g, '');
    var em = (f.email || all).match(/[\w.+-]+@[\w-]+\.[\w.-]+/); if (em) out.email = em[0];
    var pinSrc = f.pincode || [f.address, f.city, free.join(' ')].join(' ').replace(ph ? ph[0] : '\u0000', ' ');
    var pin = pinSrc.match(/(?:^|\D)([1-9]\d{2}\s?\d{3})(?!\d)/); if (pin) out.pincode = pin[1].replace(/\s/g, '');
    if (tidy(f.name)) out.name = tidy(f.name);
    var strip = function (v) { // the phone, pincode and email are in their own boxes
      if (ph) v = v.replace(ph[0], ' '); if (em) v = v.replace(em[0], ' '); if (pin && !f.pincode) v = v.replace(pin[1], ' ');
      return tidy(v.replace(/\s*[,-]\s*$/, ''));
    };
    if (!out.name && !Object.keys(f).length) { // no labels: the old way — a short line without numbers is the name
      var lines = free.map(strip).filter(Boolean);
      // all on one line ("Rahul Menon, House 12, MG Road, Kochi 682016, 98…"): the parts are split at the commas
      var one = lines.length === 1 && lines[0].indexOf(',') > 0;
      if (one) lines = lines[0].split(',').map(function (x) { return tidy(x); }).filter(Boolean);
      // the name: a short line without numbers (on one line, only the first part — then a house name is not taken)
      var nl = (one ? lines.slice(0, 1) : lines).find(function (l) { return !/\d/.test(l) && l.split(' ').length <= 4 && l.length <= 40 && !/\b(road|rd|street|st|nagar|lane|house|po|p\.o|junction|jn|colony|kerala|india)\b/i.test(l); });
      if (nl) { out.name = nl; lines.splice(lines.indexOf(nl), 1); }
      if (lines.length) out.address = lines.join(', ');
    } else {
      var addr = [f.address, f.city, f.state].map(function (v) { return v ? strip(v) : ''; }).filter(Boolean);
      if (!f.address && free.length) addr.unshift(strip(free.join(', ')));
      if (tidy(f.landmark)) addr.push('Landmark: ' + tidy(f.landmark));
      if (addr.filter(Boolean).length) out.address = addr.filter(Boolean).join(', ');
    }
    if (tidy(f.courier)) out.courier = tidy(f.courier);
    return out;
  }
  window.loomaParseDetails = parseDetails;
})();
