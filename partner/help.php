<?php
// Partner: Help — the tutorial video (link set by Looma in Partners → Payment setup) and a step guide in English / Malayalam.
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partner_money.php';
require __DIR__ . '/../inc/partner_ui.php';

$pu = require_partner();

/** The video link as something a page can show: ['youtube'|'drive'|'file'|'link', url] or null. */
function partner_help_embed(string $url): ?array
{
    if (!preg_match('~^https?://~i', $url)) {
        return null;
    }
    if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})~i', $url, $m)) {
        return ['youtube', 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?rel=0'];
    }
    if (preg_match('~drive\.google\.com/(?:file/d/|open\?id=)([\w-]{20,})~i', $url, $m)) {
        return ['drive', 'https://drive.google.com/file/d/' . $m[1] . '/preview'];
    }
    if (preg_match('~\.(mp4|webm|mov)(\?.*)?$~i', $url)) {
        return ['file', $url];
    }
    return ['link', $url];
}

$video = partner_help_embed((string)setting('partner_help_video', ''));
$wa = partner_wa_number();
// [title EN, title ML, [[step EN, step ML], …], link, link text]
$guide = [
    ['Log in', 'ലോഗിൻ', [
        ['Open partners.loomaapparels.com and type the username and password Looma gave you.', 'partners.loomaapparels.com തുറന്ന് Looma തന്ന username, password ടൈപ്പ് ചെയ്യുക.'],
        ['New? “Create a partner account”, read and tick the Terms & Conditions, then pay the joining ₹1,000 by UPI and send the screenshot. It is not a fee: it goes into your wallet for your orders. Looma then switches your account on.', 'പുതിയതാണോ? “Create a partner account”, Terms & Conditions വായിച്ച് ടിക്ക് ചെയ്യുക, പിന്നെ UPI വഴി ജോയിനിംഗ് ₹1,000 അടച്ച് സ്ക്രീൻഷോട്ട് അയക്കുക. ഇത് ഫീസ് അല്ല: നിങ്ങളുടെ വാലറ്റിൽ വരും, ഓർഡറുകൾക്ക് ഉപയോഗിക്കാം. പിന്നെ Looma അക്കൗണ്ട് ഓൺ ചെയ്യും.'],
        ['On a phone, “Add to Home screen” to open it like an app.', 'ഫോണിൽ “Add to Home screen” ചെയ്താൽ ഒരു ആപ്പ് പോലെ തുറക്കാം.'],
        ['5 wrong passwords lock the login for 15 minutes. Forgot it? Tap “Forgot password?”, type your username and the mobile number you gave Looma. Looma calls that number to check it is you and approves — then set a new password on the same phone. Logged in? My account → Change password.', '5 തവണ തെറ്റായ പാസ്‌വേഡ് അടിച്ചാൽ 15 മിനിറ്റ് ലോക്ക് ആകും. മറന്നോ? “Forgot password?” ടാപ്പ് ചെയ്ത് username-ഉം Looma-ക്ക് കൊടുത്ത മൊബൈൽ നമ്പറും ടൈപ്പ് ചെയ്യുക. നിങ്ങളാണോ എന്ന് ഉറപ്പാക്കാൻ Looma ആ നമ്പറിൽ വിളിച്ച് Approve ചെയ്യും — പിന്നെ അതേ ഫോണിൽ പുതിയ പാസ്‌വേഡ് ഇടാം. ലോഗിൻ ചെയ്തിട്ടുണ്ടോ? My account → Change password.'],
    ], '', ''],
    ['Create a product', 'പ്രോഡക്റ്റ് ഉണ്ടാക്കുക', [
        ['Products → ＋ Create your product. Step 1: tap the T-shirt picture (its price is on it), then a colour.', 'Products → ＋ Create your product. സ്റ്റെപ്പ് 1: ടീ-ഷർട്ടിന്റെ ചിത്രത്തിൽ ടാപ്പ് ചെയ്യുക (വില അതിലുണ്ട്), പിന്നെ ഒരു കളർ.'],
        ['“Make it here”: tap Front, Back, Left sleeve or Right sleeve, then upload your design or add text. Drag it to move it.', '“Make it here”: Front, Back, Left sleeve, Right sleeve ഇതിൽ ടാപ്പ് ചെയ്ത് ഡിസൈൻ അപ്‌ലോഡ് ചെയ്യുക അല്ലെങ്കിൽ ടെക്സ്റ്റ് ചേർക്കുക. നീക്കാൻ ഡ്രാഗ് ചെയ്യുക.'],
        ['Pick the print size in step 1 (Front, Back, Sleeve): Pocket, A6, A5, A4, A3 or A2 — your design on the mock-up takes it. Two separate designs on one side (e.g. a chest logo and a big print)? A “2nd design” box shows: each has its own size and price. In between sizes: “Custom size? Tap here” and type the width.', 'സ്റ്റെപ്പ് 1-ൽ പ്രിന്റ് സൈസ് (Front, Back, Sleeve): Pocket, A6, A5, A4, A3, A2 — മോക്കപ്പിലെ ഡിസൈൻ ആ സൈസ് ആകും. ഒരു വശത്ത് രണ്ട് വേറെ ഡിസൈനുകൾ (ഉദാ: ചെസ്റ്റ് ലോഗോയും വലിയ പ്രിന്റും)? “2nd design” ബോക്സ് വരും: ഓരോന്നിനും വേറെ സൈസും വിലയും. ഇടയിലുള്ള സൈസ്: “Custom size? Tap here” — വീതി ടൈപ്പ് ചെയ്യുക.'],
        ['Neck label with your brand: free with an A4 / A3 / A2 print. Give the product a name.', 'നിങ്ങളുടെ ബ്രാൻഡ് നെക്ക് ലേബൽ: A4 / A3 / A2 പ്രിന്റിനൊപ്പം ഫ്രീ. പ്രോഡക്റ്റിന് പേര് നൽകുക.'],
        ['Original design file (needed): tap “⬆ Upload original design file” and pick your full-size design (PNG, PDF, AI, PSD …) — it goes straight to Looma’s Google Drive; keep the page open while the bar fills. Or paste a Google Drive link. Please don’t send design files on WhatsApp. Text made in the designer is sent by itself. Then Save.', 'ഒറിജിനൽ ഡിസൈൻ ഫയൽ (നിർബന്ധം): “⬆ Upload original design file” ടാപ്പ് ചെയ്ത് ഫുൾ സൈസ് ഡിസൈൻ (PNG, PDF, AI, PSD …) തിരഞ്ഞെടുക്കുക — അത് നേരെ Looma-യുടെ Google Drive-ലേക്ക് പോകും; ബാർ നിറയുന്നത് വരെ പേജ് തുറന്ന് വയ്ക്കുക. അല്ലെങ്കിൽ Google Drive ലിങ്ക് പേസ്റ്റ് ചെയ്യുക. ഡിസൈൻ ഫയൽ WhatsApp-ൽ അയക്കരുത്. ഡിസൈനറിൽ ചേർത്ത ടെക്സ്റ്റ് തനിയെ പോകും. പിന്നെ Save.'],
        ['Need help? Tap “Need help? WhatsApp Looma” — what you filled in goes with it, and Looma makes the design or product with you.', 'സഹായം വേണോ? “Need help? WhatsApp Looma” ടാപ്പ് ചെയ്യുക — നിങ്ങൾ ചേർത്ത വിവരം കൂടെ പോകും, Looma ഡിസൈൻ / പ്രോഡക്റ്റ് ഉണ്ടാക്കാൻ സഹായിക്കും.'],
    ], 'partner/designs.php?new=1', 'Create a product'],
    ['Products made by Looma', 'Looma ഉണ്ടാക്കിയ പ്രോഡക്റ്റുകൾ', [
        ['Embroidery and special prints: Looma makes the product for you. It shows “Made by Looma” with its fixed price.', 'എംബ്രോയ്ഡറി, പ്രത്യേക പ്രിന്റുകൾ: Looma നിങ്ങൾക്കായി പ്രോഡക്റ്റ് ഉണ്ടാക്കും. “Made by Looma”, ഉറപ്പിച്ച വിലയോടെ കാണാം.'],
        ['You choose its T-shirts and colours (tap “Colours”). The design and print stay — message Looma to change them.', 'അതിന്റെ ടീ-ഷർട്ടും കളറുകളും നിങ്ങൾ തിരഞ്ഞെടുക്കാം (“Colours”). ഡിസൈനും പ്രിന്റും മാറില്ല — മാറ്റാൻ Looma-യെ അറിയിക്കുക.'],
    ], 'partner/designs.php', 'Products'],
    ['Recharge your wallet', 'വാലറ്റ് റീചാർജ്', [
        ['Money → Recharge. Type the amount — the QR fills it in.', 'Money → Recharge. തുക ടൈപ്പ് ചെയ്യുക — QR-ൽ തുക തനിയെ വരും.'],
        ['Scan with GPay / PhonePe / Paytm, or tap the app button on the phone.', 'GPay / PhonePe / Paytm കൊണ്ട് സ്കാൻ ചെയ്യുക, അല്ലെങ്കിൽ ഫോണിൽ ആപ്പ് ബട്ടൺ അമർത്തുക.'],
        ['Add the payment screenshot and tap Send. Looma checks it and adds it to your wallet.', 'പേയ്‌മെന്റ് സ്ക്രീൻഷോട്ട് ചേർത്ത് Send അമർത്തുക. Looma ചെക്ക് ചെയ്ത് വാലറ്റിൽ ചേർക്കും.'],
    ], 'partner/money.php#recharge', 'Recharge'],
    ['Send an order', 'ഓർഡർ അയക്കുക', [
        ['＋ New order → search your product or tap “▦ All” to pick from all; choose colour, size and quantity. Another print = “＋ Add another product”.', '＋ New order → പ്രോഡക്റ്റ് സെർച്ച് ചെയ്യുക, അല്ലെങ്കിൽ “▦ All” അമർത്തി എല്ലാത്തിൽ നിന്നും എടുക്കുക; കളർ, സൈസ്, എണ്ണം. വേറെ പ്രിന്റ് = “＋ Add another product”.'],
        ['Print: front and back size (Pocket, A6, A5, A4, A3, A2 or No print) and the sleeve if any. All “No print” = plain T-shirt.', 'Print: front, back സൈസ് (Pocket, A6, A5, A4, A3, A2 അല്ലെങ്കിൽ No print), sleeve ഉണ്ടെങ്കിൽ അതും. എല്ലാം “No print” = പ്ലെയിൻ ടീ-ഷർട്ട്.'],
        ['Deliver to: “My customer” (name, phone, address, pincode) or “To me”.', 'Deliver to: “My customer” (പേര്, ഫോൺ, അഡ്രസ്, പിൻകോഡ്) അല്ലെങ്കിൽ “To me”.'],
        ['Prepaid or COD (type the COD amount). Tap “Order total ›” to see the full bill, then Send order. Its money is held from your wallet until Looma accepts it.', 'Prepaid അല്ലെങ്കിൽ COD (COD തുക ടൈപ്പ് ചെയ്യുക). “Order total ›” ടാപ്പ് ചെയ്താൽ മുഴുവൻ ബിൽ കാണാം, പിന്നെ Send order. Looma accept ചെയ്യുന്നത് വരെ ആ തുക വാലറ്റിൽ മാറ്റിവെക്കും.'],
        ['Not finished? It is kept as a draft on this phone — come back later.', 'പൂർത്തിയായില്ലേ? ഈ ഫോണിൽ ഡ്രാഫ്റ്റ് ആയി സൂക്ഷിക്കും — പിന്നീട് തുടരാം.'],
    ], 'partner/order.php?new=1', 'New order'],
    ['Many orders at once (Excel)', 'ഒരുമിച്ച് ഒരുപാട് ഓർഡറുകൾ (Excel)', [
        ['New order → “Upload Excel”. Download the sample sheet.', 'New order → “Upload Excel”. സാമ്പിൾ ഷീറ്റ് ഡൗൺലോഡ് ചെയ്യുക.'],
        ['One row per T-shirt line. Rows with the same order no. become one order.', 'ഓരോ ലൈനും ഓരോ row. ഒരേ order no. ഉള്ള rows ഒരു ഓർഡർ ആകും.'],
        ['Upload, check the preview, fix red rows, then Send all.', 'അപ്‌ലോഡ് ചെയ്ത്, preview നോക്കി, ചുവന്ന rows ശരിയാക്കി, Send all അമർത്തുക.'],
    ], 'partner/bulk.php', 'Upload Excel'],
    ['Orders from your Shopify', 'നിങ്ങളുടെ Shopify ഓർഡറുകൾ', [
        ['Shopify orders use the print sizes saved on the product (set when you import or create it). Only if a product has none, its order shows “Choose print size”: pick front / back / sleeve and Save — they are saved on the product for its next orders.', 'Shopify ഓർഡറുകൾ പ്രോഡക്റ്റിൽ സേവ് ചെയ്ത പ്രിന്റ് സൈസ് എടുക്കും (ഇമ്പോർട്ട് ചെയ്യുമ്പോഴോ ഉണ്ടാക്കുമ്പോഴോ). സൈസ് ഇല്ലാത്ത പ്രോഡക്റ്റിന്റെ ഓർഡറിൽ മാത്രം “Choose print size” വരും: front / back / sleeve തിരഞ്ഞെടുത്ത് Save — അടുത്ത ഓർഡറുകൾക്കായി പ്രോഡക്റ്റിൽ സേവ് ആകും.'],
        ['Looma takes the order only after that. Size goes by the design’s width: up to 5.85 in is A5, up to 8.3 in A4, a little wider A3; a design taller than that size goes one size up.', 'അതിന് ശേഷം മാത്രമേ Looma ഓർഡർ എടുക്കൂ. സൈസ് ഡിസൈനിന്റെ വീതി നോക്കി: 5.85 in വരെ A5, 8.3 in വരെ A4, അൽപം കൂടിയാൽ A3; ആ സൈസിനേക്കാൾ ഉയരം കൂടിയാൽ ഒരു സൈസ് കൂടും.'],
    ], 'partner/index.php', 'Orders'],
    ['Change or cancel', 'മാറ്റുക / ക്യാൻസൽ', [
        ['While the order is “Waiting for Looma”, open it and tap ✎ Change or ✕ Cancel at the top.', 'ഓർഡർ “Waiting for Looma” ആയിരിക്കുമ്പോൾ തുറന്ന് മുകളിലെ ✎ Change അല്ലെങ്കിൽ ✕ Cancel അമർത്തുക.'],
        ['After Looma accepts it, use “Request a change” — Looma replies.', 'Looma accept ചെയ്ത ശേഷം “Request a change” ഉപയോഗിക്കുക — Looma മറുപടി തരും.'],
    ], '', ''],
    ['Track and ship', 'ട്രാക്ക് ചെയ്യുക', [
        ['Orders shows each order: accepted, printing, packed, shipped, with the tracking number.', 'Orders-ൽ ഓരോ ഓർഡറും കാണാം: accepted, printing, packed, shipped, ട്രാക്കിംഗ് നമ്പറോടെ.'],
        ['Shipped? Tap “📤 Send tracking” — WhatsApp opens to your customer with the tracking link (your brand, not Looma).', 'ഷിപ്പ് ആയോ? “📤 Send tracking” അമർത്തുക — കസ്റ്റമറുടെ WhatsApp ട്രാക്കിംഗ് ലിങ്കോടെ തുറക്കും (നിങ്ങളുടെ ബ്രാൻഡ്, Looma അല്ല).'],
        ['“↻ Order again” sends the same T-shirts to the same customer in one tap.', '“↻ Order again” — അതേ ടീ-ഷർട്ടുകൾ അതേ കസ്റ്റമർക്ക് ഒറ്റ ടാപ്പിൽ.'],
        ['Booked your own courier? Upload the courier label on the order.', 'സ്വന്തം കൊറിയർ ബുക്ക് ചെയ്തോ? ഓർഡറിൽ courier label അപ്‌ലോഡ് ചെയ്യുക.'],
    ], 'partner/index.php', 'Orders'],
    ['COD money', 'COD പണം', [
        ['When the courier pays Looma for your COD orders, it shows in Money.', 'COD ഓർഡറുകളുടെ പണം കൊറിയർ Looma-ക്ക് തരുമ്പോൾ അത് Money-ൽ കാണാം.'],
        ['Money → Get COD money: add your bank account once, then “Send to my bank”. Or “Move to wallet” to use it for your next orders.', 'Money → Get COD money: ബാങ്ക് അക്കൗണ്ട് ഒരിക്കൽ ചേർക്കുക, പിന്നെ “Send to my bank”. അല്ലെങ്കിൽ “Move to wallet” — അടുത്ത ഓർഡറുകൾക്ക്.'],
    ], 'partner/money.php?v=payout', 'Get COD money'],
    ['Customers, report, statement', 'കസ്റ്റമർ, റിപ്പോർട്ട്, സ്റ്റേറ്റ്മെന്റ്', [
        ['Customers: everyone you sent to — tap ＋ New order and the address is filled in.', 'Customers: നിങ്ങൾ അയച്ച എല്ലാവരും — ＋ New order അമർത്തിയാൽ അഡ്രസ് തനിയെ വരും.'],
        ['Sales report: orders, T-shirts, COD, returns, best products, sizes and colours.', 'Sales report: ഓർഡർ, ടീ-ഷർട്ട്, COD, റിട്ടേൺ, കൂടുതൽ വിറ്റ പ്രോഡക്റ്റ്, സൈസ്, കളർ.'],
        ['Monthly statement: every payment and order of a month — Print / Save PDF.', 'Monthly statement: ഒരു മാസത്തെ എല്ലാ പേയ്‌മെന്റും ഓർഡറും — Print / Save PDF.'],
        ['Products → 💰 calculator: type your selling price to see your profit.', 'Products → 💰 calculator: വിൽക്കുന്ന വില ടൈപ്പ് ചെയ്താൽ ലാഭം കാണാം.'],
    ], 'partner/customers.php', 'Customers'],
    ['Your account', 'നിങ്ങളുടെ അക്കൗണ്ട്', [
        ['Tap your letter (top right) → My account.', 'മുകളിൽ വലത്തുള്ള നിങ്ങളുടെ അക്ഷരം → My account.'],
        ['Set the return address and brand name printed on labels, change your password, add team logins.', 'ലേബലിലെ return address, brand name സെറ്റ് ചെയ്യാം, പാസ്‌വേഡ് മാറ്റാം, ടീമിന് login ചേർക്കാം.'],
    ], 'partner/account.php', 'My account'],
    ['Good to know', 'അറിഞ്ഞിരിക്കേണ്ടവ', [
        ['Colours may vary slightly between production batches. Order one sample and confirm the colour before a bulk order.', 'ഓരോ പ്രൊഡക്ഷൻ ബാച്ചിലും നിറം ചെറുതായി മാറാം. വലിയ ഓർഡറിന് മുമ്പ് ഒരു സാമ്പിൾ ഓർഡർ ചെയ്ത് നിറം ഉറപ്പാക്കുക.'],
        ['Photos and mock-ups are for reference. Real colours can look a little different on screens and in print.', 'ഫോട്ടോകളും മോക്കപ്പുകളും റഫറൻസിന് മാത്രം. യഥാർത്ഥ നിറം സ്ക്രീനിലും പ്രിന്റിലും ചെറുതായി വ്യത്യാസപ്പെടാം.'],
        ['Measurements may vary by ±0.5 inch. Check the size chart before ordering.', 'അളവുകളിൽ ±0.5 ഇഞ്ച് വ്യത്യാസം വരാം. ഓർഡർ ചെയ്യുന്നതിന് മുമ്പ് സൈസ് ചാർട്ട് നോക്കുക.'],
        ['Send high-resolution print files (300 dpi PNG or PDF). Looma is not responsible for blurry prints from low-quality files.', 'ഹൈ റെസല്യൂഷൻ പ്രിന്റ് ഫയൽ (300 dpi PNG / PDF) അയക്കുക. ക്വാളിറ്റി കുറഞ്ഞ ഫയലിൽ നിന്നുള്ള മങ്ങിയ പ്രിന്റിന് Looma ഉത്തരവാദിയല്ല.'],
        ['Cotton may shrink slightly after washing. Print colours can differ slightly from the screen.', 'കഴുകിയ ശേഷം കോട്ടൺ ചെറുതായി ചുരുങ്ങാം. പ്രിന്റിന്റെ നിറം സ്ക്രീനിൽ കാണുന്നതിൽ നിന്ന് ചെറുതായി മാറാം.'],
        ['Orders start only after the design and payment are confirmed. They can’t be changed or cancelled once production starts.', 'ഡിസൈനും പേയ്മെന്റും ഉറപ്പായ ശേഷമേ ഓർഡർ തുടങ്ങൂ. പ്രൊഡക്ഷൻ തുടങ്ങിയാൽ മാറ്റാനോ ക്യാൻസൽ ചെയ്യാനോ പറ്റില്ല.'],
        ['Printed and custom items can’t be returned unless there is a production defect. Report it with an unboxing video within 48 hours of delivery.', 'പ്രൊഡക്ഷൻ തകരാർ ഇല്ലെങ്കിൽ പ്രിന്റ് ചെയ്ത / കസ്റ്റം ഐറ്റങ്ങൾ തിരിച്ചെടുക്കില്ല. ഡെലിവറി കഴിഞ്ഞ് 48 മണിക്കൂറിനുള്ളിൽ അൺബോക്സിങ് വീഡിയോ സഹിതം അറിയിക്കുക.'],
        ['Prices may change without notice. GST extra; shipping is charged separately.', 'വില മുന്നറിയിപ്പില്ലാതെ മാറാം. GST വേറെ; ഷിപ്പിങ് ചാർജ് വേറെ.'],
    ], '', ''],
];

partner_head('Help', '', $pu);
?>
<a class="pt-back" href="<?= h(base_url('partner/index.php')) ?>">‹ Home</a>
<div class="pt-head"><h1 class="pt-title">Help</h1>
  <div class="pt-seg pt-lang" role="group" aria-label="Language"><button type="button" data-lang="en" class="on">English</button><button type="button" data-lang="ml">മലയാളം</button></div></div>

<section class="pt-video" aria-label="Tutorial video">
<?php if (!$video): ?>
  <div class="pt-video-soon"><span aria-hidden="true">▶</span><b>Tutorial video coming soon</b><small>Till then, follow the steps below<?= $wa ? ' or ask Looma on WhatsApp' : '' ?>.</small></div>
<?php elseif ($video[0] === 'youtube' || $video[0] === 'drive'): ?>
  <div class="pt-video-box"><iframe src="<?= h($video[1]) ?>" title="Looma partner tutorial" loading="lazy" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen></iframe></div>
<?php elseif ($video[0] === 'file'): ?>
  <div class="pt-video-box"><video src="<?= h($video[1]) ?>" controls playsinline preload="metadata"></video></div>
<?php else: ?>
  <a class="pt-btn filled wide" href="<?= h($video[1]) ?>" target="_blank" rel="noopener">▶ Watch the tutorial video</a>
<?php endif; ?>
</section>

<ol class="pt-guide">
<?php foreach ($guide as $i => [$ten, $tml, $steps, $href, $lbl]): ?>
  <li><details<?= $i === 0 ? ' open' : '' ?>><summary><i aria-hidden="true"><?= $i + 1 ?></i><span lang="en"><?= h($ten) ?></span><span lang="ml" hidden><?= h($tml) ?></span></summary>
    <ol><?php foreach ($steps as [$en, $ml]): ?><li><span lang="en"><?= h($en) ?></span><span lang="ml" hidden><?= h($ml) ?></span></li><?php endforeach; ?></ol>
    <?php if ($href): ?><a class="pt-btn tinted" href="<?= h(base_url($href)) ?>"><?= h($lbl) ?> ›</a><?php endif; ?>
  </details></li>
<?php endforeach; ?>
</ol>
<p class="pt-sub pt-help-wa"><a href="<?= h(base_url('partner/terms.php')) ?>">Terms &amp; Conditions</a></p>
<?php if ($wa): ?><p class="pt-sub pt-help-wa">Still stuck? <a href="https://wa.me/<?= h($wa) ?>" target="_blank" rel="noopener">Message Looma on WhatsApp</a>.</p><?php endif; ?>
<script>
(function () {
  var KEY = 'looma_pt_help_lang';
  function set(l) {
    document.querySelectorAll('.pt-guide [lang]').forEach(function (e) { e.hidden = e.getAttribute('lang') !== l; });
    document.querySelectorAll('.pt-lang button').forEach(function (b) { b.classList.toggle('on', b.dataset.lang === l); b.setAttribute('aria-pressed', b.dataset.lang === l); });
    try { localStorage.setItem(KEY, l); } catch (e) {}
  }
  document.querySelectorAll('.pt-lang button').forEach(function (b) { b.addEventListener('click', function () { set(b.dataset.lang); }); });
  var l = 'en'; try { l = localStorage.getItem(KEY) || 'en'; } catch (e) {}
  set(l);
})();
</script>
<?php partner_foot();
