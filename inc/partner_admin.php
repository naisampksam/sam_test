<?php
// Staff side of partners: shared bits for the Partners home, one partner's page and Partner orders —
// the portal address, WhatsApp messages with ready text, and “See their portal” (read only, for the admin).
declare(strict_types=1);

require_once __DIR__ . '/partners.php';
require_once __DIR__ . '/partner_money.php';

/** Address partners log in at (partners.<domain> on the live site, /partner/ elsewhere). */
function partner_portal_url(): string
{
    return is_erp_site()
        ? 'https://partners.' . preg_replace('/^(erp|www|orders)\./', '', strtolower(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'loomaapparels.com'))[0])) . '/'
        : base_url('partner/');
}

/** The partner's WhatsApp number: their phone, else the first login's (none → null). */
function partner_phone_wa(array $p): ?string
{
    return wa_number((string)($p['phone'] ?? '')) ?? wa_number((string)($p['ret_phone'] ?? ''));
}

/** wa.me link with a ready message to the partner (null when there is no phone). */
function partner_wa_link(array $p, string $text = ''): ?string
{
    $n = partner_phone_wa($p);
    return $n ? 'https://wa.me/' . $n . ($text !== '' ? '?text=' . rawurlencode($text) : '') : null;
}

/**
 * One-tap WhatsApp reminders for a partner, with the text filled in: [key => [label, text, suggested now?]].
 * Suggested = what fits their account today (wallet low, payment overdue, COD money ready).
 */
function partner_wa_reminders(array $p, ?array $acct = null): array
{
    $acct ??= partner_account($p);
    $portal = preg_replace('~^https?://~', '', rtrim(partner_portal_url(), '/'));
    $hi = 'Hi ' . $p['name'] . ', ';
    $bal = (float)$acct['balance'];
    $low = $p['pay_mode'] === 'wallet' && $bal < 500;
    $out = [];
    $out['wallet'] = ['💳 Wallet low', $hi . 'your Looma wallet balance is ₹' . inr_number($bal, 2) . '. Please recharge so we can accept your next orders: ' . $portal . ' → Money → Recharge. Thank you!', $low];
    $out['due'] = ['⏰ Payment due', $hi . '₹' . inr_number(max(0, -$bal), 2) . ' is due to Looma' . (!empty($acct['due_by']) ? ' (by ' . fmt_date($acct['due_by']) . ')' : '') . '. Please pay and send the screenshot: ' . $portal . ' → Money. Thank you!', $bal < 0 && $p['pay_mode'] !== 'wallet'];
    $out['cod'] = ['💰 COD money ready', $hi . 'your COD money ₹' . inr_number((float)$acct['cod_available'], 2) . ' is ready. Open ' . $portal . ' → Money → Get COD money to send it to your bank or move it to your wallet.', (float)$acct['cod_available'] > 0];
    $out['hello'] = ['💬 Message', $hi, false];
    if ($p['pay_mode'] === 'wallet') { // only the reminders that fit how they pay
        unset($out['due']);
    } else {
        unset($out['wallet']);
    }
    if ((float)$acct['cod_available'] <= 0) {
        unset($out['cod']);
    }
    return $out;
}

/** WhatsApp text telling a partner one of their orders is shipped (with tracking if known). */
function partner_wa_shipped_text(array $p, array $po, array $o): string
{
    $t = trim((string)($o['courier'] ?? '') . ' ' . (string)($o['tracking_no'] ?? ''));
    return 'Hi ' . $p['name'] . ', your order ' . $po['ref'] . ' for ' . $po['ship_name'] . ' is shipped' . ($t !== '' ? ' — ' . $t : '') . '. Thank you!';
}
