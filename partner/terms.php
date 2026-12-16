<?php
// Partner Terms & Conditions (English). Open to everyone: the sign-up form links here and the partner
// ticks “I agree” (saved with the date and PARTNER_TERMS_VER). Change PARTNER_TERMS_VER in inc/partners.php when
// these terms change.
require __DIR__ . '/../inc/bootstrap.php';
require __DIR__ . '/../inc/partners.php';
require __DIR__ . '/../inc/partner_money.php';
require __DIR__ . '/../inc/partner_ui.php';

start_session();
$co = setting('company_name', 'Looma Apparels');
$fee = partner_join_fee();
$feeTxt = '₹' . inr_number($fee > 0 ? $fee : 1000);
$wa = partner_wa_number();
// [title, [point, …]]
$terms = [
    ['About these terms', [
        "These terms are between you (the partner: your business and everyone who uses your logins) and $co, Kerala, India (“Looma”). By creating an account or using the partner app you agree to them.",
        'Looma may change these terms. The new terms are shown here with a new date; using the app after that means you accept them.',
    ]],
    ['Your account', [
        'Give true details: business name, your name, mobile, email, GSTIN (if any) and address. One account per business.',
        'Looma checks every sign-up and may approve or refuse it without giving a reason.',
        'Keep your password secret. You are responsible for everything done with your logins. Tell Looma at once if you think someone else knows your password.',
        'After 5 wrong passwords a login is locked for 15 minutes, to stop password guessing.',
    ]],
    ['Joining amount and wallet', [
        "A new partner pays a joining amount ($feeTxt) by UPI. It is not a fee: when Looma approves the account it goes into your wallet and is used for your orders.",
        'A sign-up that does not pay within 7 days is closed. If Looma refuses a sign-up, money already received is paid back to the account it came from.',
        'Wallet money is only for Looma orders. It earns no interest and is not a deposit. When an account is closed, the balance (after what you owe) is paid back by bank transfer.',
    ]],
    ['Payments — no fake screenshots', [
        'Money counts only when it reaches Looma’s bank. Looma checks every payment screenshot and UTR against its bank statement before it is added.',
        'A fake or edited screenshot, a wrong UTR or a payment taken back (chargeback) closes the account at once. Orders are stopped, the amount is charged back, and Looma may take legal action.',
        'Pay what you owe by the due date shown in Money. Looma may hold new orders while money is overdue.',
    ]],
    ['Prices, bills and GST', [
        'Prices are the ones shown in the app when you send the order (T-shirt, print, packing, shipping, COD charge). GST is added as per law. Looma may change prices for new orders.',
        'With a GSTIN you get a GST invoice for each order. Check your bills and tell Looma about any mistake within 7 days.',
    ]],
    ['Designs you upload — copyright and content', [
        'Upload only designs you own or have permission to use. Do NOT use logos, brand names, characters, film / sports / music artwork or photos of other people or companies (for example Nike, Adidas, Marvel, Disney, IPL teams, film posters).',
        'No offensive or illegal prints: nothing sexual or nude, hateful, abusive, violent, against any religion, caste, community or gender, political hate, drugs, weapons, or insults to the national flag or emblem.',
        'Looma is not responsible for any copyright or trademark issue in your designs. As the brand, you are fully responsible for it.',
        'You alone are responsible for your designs. If anyone makes a claim (copyright, trademark, police complaint), you pay all costs and losses of Looma.',
        'Looma may refuse, stop or cancel any order or product with such a design — even after it is accepted — and may close the account. Money for work already done is not paid back.',
        'Your designs stay yours. You allow Looma to store and print them for your orders only. Looma never sells your designs to others.',
    ]],
    ['Print quality and mock-ups', [
        'The mock-up is only a preview. Printed colours, size and position can differ a little from the screen. Fabric colours can vary slightly between batches.',
        'Upload clear, high-resolution files (300 DPI at print size). Looma is not responsible for blur or poor results from low-quality files.',
        'Check your order before sending: design, T-shirt, colour, sizes and address. Mistakes in what you sent are not Looma’s fault.',
    ]],
    ['Orders, cancelling and shipping', [
        'An order is final when Looma accepts it. You can cancel only while it is “Waiting for Looma”. Changes after that are a request; Looma may say no once printing has started.',
        'Making and shipping times are estimates. Looma is not responsible for courier delays, loss by the courier or delays from events outside its control (strikes, floods, holidays, power cuts).',
        'Give the right customer name, phone, address and pincode. Parcels that come back because of a wrong address or a customer who refused (RTO) are charged as per your price list.',
    ]],
    ['COD, returns and stock', [
        'COD money is added to your account when the courier pays it to Looma, not when the parcel is delivered.',
        'Printed T-shirts that come back (RTO) go into your return stock. You can send them again (packing + shipping only). Custom-printed T-shirts are not taken back for a refund.',
        'A printing fault or damage made by Looma must be reported with photos within 3 days of delivery. Looma will reprint or give credit after checking.',
        'Return stock not used within 90 days may be cleared by Looma after telling you.',
    ]],
    ['Your customers and your data', [
        'Looma uses your details and your customers’ names, phones and addresses only to make, ship and bill your orders, and shares them only with the courier and as the law needs.',
        'You must have your customers’ permission to share their details with Looma for delivery.',
        'Payment screenshots are deleted from the server 30 days after they are checked. Bills are kept as the GST law needs.',
    ]],
    ['Fair use of the app', [
        'Do not try to break into the app, see other partners’ data, overload it, copy it with bots or share your login outside your business.',
        'Be respectful with the Looma team on calls, WhatsApp and in the app.',
    ]],
    ['Closing an account and limits', [
        'You can stop any time by telling Looma. Looma may suspend or close an account that breaks these terms, does not pay, or is not used for 12 months.',
        'Looma’s total responsibility for an order is at most the amount you paid for that order. Looma is not responsible for your lost profit or business.',
        'You are a separate business, not an agent or employee of Looma. You must not use Looma’s name to sell.',
        'These terms follow the laws of India. Any dispute is decided by the courts in Kerala.',
    ]],
];

partner_head('Terms & Conditions', '', current_partner_user());
?>
<a class="pt-back" href="<?= h(base_url(current_partner_user() ? 'partner/help.php' : 'partner/register.php')) ?>">‹ Back</a>
<div class="pt-head"><h1 class="pt-title">Terms &amp; Conditions</h1></div>
<p class="pt-sub pt-terms-date">Partner terms of <?= h($co) ?> · updated <?= h(fmt_date(PARTNER_TERMS_VER)) ?></p>

<ol class="pt-guide pt-termlist">
<?php foreach ($terms as $i => [$title, $points]): ?>
  <li><details open><summary><i aria-hidden="true"><?= $i + 1 ?></i><span><?= h($title) ?></span></summary>
    <ul><?php foreach ($points as $pt): ?><li><?= h($pt) ?></li><?php endforeach; ?></ul>
  </details></li>
<?php endforeach; ?>
</ol>
<p class="pt-sub">Questions?<?= $wa ? ' <a href="https://wa.me/' . h($wa) . '" target="_blank" rel="noopener">Message Looma on WhatsApp</a>' : ' Contact Looma Apparels' ?>.</p>
<?php partner_foot();
