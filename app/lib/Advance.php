<?php
/**
 * Employee claims & advances (v2.67.0).
 *  - Claim category: 'reimb' = Self Expense Claim, 'settle' = Advance + Self Expense Claim (settlement against one advance).
 *    An Advance Request is a row in opex_advances (never a claim, never counted in the OPEX budget).
 *  - A settlement claim is linked to ONE advance (opex_claims.advance_id). The ERP adjusts the advance against the verified
 *    claim amounts, oldest claim first, capped at the amount issued. Net payable = verified - adjusted.
 *  - Leftover after a claim: Section E chooses "keep open for the next claim" (settle_final = 0) or
 *    "close - employee refunds the balance" (settle_final = 1) -> Refund Pending until the refund is recorded.
 *  - The OPEX budget is unchanged: a claim counts its verified Amount when its payment / settled date is entered.
 *  - Advances without an Advance Code and without linked claims keep the old automatic Recovery % method (recalc_opex_pair).
 */
declare(strict_types=1);

const OADV_ST = [
    'requested' => 'Requested', 'finance' => 'In Finance (not paid yet)', 'issued' => 'Issued / Outstanding', 'partial' => 'Partially Settled',
    'refund' => 'Refund Pending', 'settled' => 'Fully Settled', 'refunded' => 'Refunded / Closed', 'cancelled' => 'Cancelled'];
const OADV_TONE = ['requested' => '', 'finance' => '', 'issued' => 'warn', 'partial' => 'warn', 'refund' => 'bad', 'settled' => 'ok', 'refunded' => 'ok', 'cancelled' => ''];
const OADV_AGE = ['a1' => '0–7 days', 'a2' => '8–15 days', 'a3' => '16–30 days', 'a4' => '31–60 days', 'a5' => 'More than 60 days'];
const OCLAIM_TYPES = ['reimb' => 'Self Expense Claim (Reimbursement)', 'settle' => 'Advance + Self Expense Claim (Advance Settlement)'];
const OCLAIM_SHORT = ['reimb' => 'Self Expense Claim', 'settle' => 'Advance Settlement'];

function oadv_ready(): bool
{
    static $ok = null;
    if ($ok === null) { try { $ok = (bool)val("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'opex_advances' AND COLUMN_NAME = 'adv_code'"); } catch (Throwable $e) { $ok = false; } }
    return $ok;
}

/** Recalculate one code-linked advance: adjusted amount on each linked settlement claim (oldest first) and on the advance. */
function recalc_opex_adv(int $advId): void
{
    if (!$advId || !oadv_ready()) return;
    $a = row('SELECT * FROM opex_advances WHERE id = ?', [$advId]);
    $claims = rows("SELECT id, amount, adv_adjusted FROM opex_claims WHERE advance_id = ? AND claim_type = 'settle' ORDER BY period_month, claim_date, id", [$advId]);
    $live = $a && $a['paid_date'] && !(int)$a['cancelled'];
    $left = $live ? (float)$a['amount'] : 0.0; $tot = 0.0;
    foreach ($claims as $c) {
        $adj = null;
        if ($c['amount'] !== null && $a) { $adj = round(max(0.0, min((float)$c['amount'], $left)), 2); $left -= $adj; $tot += $adj; }
        if (($adj === null) !== ($c['adv_adjusted'] === null) || abs((float)$c['adv_adjusted'] - (float)$adj) > 0.004)
            q('UPDATE opex_claims SET adv_adjusted = ? WHERE id = ?', [$adj, $c['id']]);
    }
    if (!$a) return;
    $new = $live ? round($tot, 2) : null;
    if (($new === null) !== ($a['adjusted_amount'] === null) || abs((float)$a['adjusted_amount'] - (float)$new) > 0.004)
        q('UPDATE opex_advances SET adjusted_amount = ? WHERE id = ?', [$new, $advId]);
}

/** Every advance with rows worked out: settled, refunded, outstanding, status, days, aging bucket, department. */
function oadv_rows(string $where = '1=1', array $pp = []): array
{
    $od = (int)setting('opex_advance_overdue_days', 30);
    $L = rows("SELECT a.*, s.department, s.designation,
                 (SELECT COUNT(*) FROM opex_claims c WHERE c.advance_id = a.id AND c.claim_type = 'settle') AS n_claims,
                 (SELECT IFNULL(SUM(c.amount),0) FROM opex_claims c WHERE c.advance_id = a.id AND c.claim_type = 'settle') AS verified_exp,
                 (SELECT IFNULL(SUM(GREATEST(IFNULL(c.amount,0) - IFNULL(c.adv_adjusted,0), 0)),0) FROM opex_claims c WHERE c.advance_id = a.id AND c.claim_type = 'settle') AS extra_pay,
                 (SELECT COUNT(*) FROM opex_claims c WHERE c.advance_id = a.id AND c.claim_type = 'settle' AND c.settle_final = 1 AND c.amount IS NOT NULL) AS n_final
               FROM opex_advances a LEFT JOIN opex_staff s ON s.name = a.staff_name WHERE $where ORDER BY a.paid_date IS NULL, a.paid_date, a.id", $pp);
    $today = strtotime('today');
    foreach ($L as &$a) {
        $issued = $a['paid_date'] && !(int)$a['cancelled'] ? (float)$a['amount'] : 0.0;
        $a['issued'] = $issued; $a['settled'] = (float)$a['adjusted_amount']; $a['refunded'] = (float)$a['refund_amount'];
        $a['out'] = $issued ? round($issued - $a['settled'] - $a['refunded'], 2) : 0.0;
        if ((int)$a['cancelled']) $st = 'cancelled';
        elseif (!$a['paid_date']) $st = $a['submission_date'] ? 'finance' : 'requested';
        elseif ($a['out'] <= 0.5) $st = $a['refunded'] > 0 ? 'refunded' : 'settled';
        elseif ((int)$a['n_final'] > 0) $st = 'refund';
        elseif ($a['settled'] > 0 || $a['refunded'] > 0) $st = 'partial';
        else $st = 'issued';
        $a['st'] = $st;
        $a['days'] = ($a['paid_date'] && in_array($st, ['issued', 'partial', 'refund'], true)) ? max(0, (int)round(($today - strtotime($a['paid_date'])) / 86400)) : null;
        $d = $a['days'];
        $a['age'] = $d === null ? '' : ($d <= 7 ? 'a1' : ($d <= 15 ? 'a2' : ($d <= 30 ? 'a3' : ($d <= 60 ? 'a4' : 'a5'))));
        $a['overdue'] = $d !== null && $d > $od;
        $a['label'] = ($a['adv_code'] ?: 'No code yet (#' . $a['id'] . ')');
    } unset($a);
    return $L;
}

/** Advances a settlement claim of this person may be linked to (open ones + the one already linked). [id => label] */
function oadv_pick(?string $staff, int $current = 0): array
{
    if (!oadv_ready()) return [];
    $out = [];
    foreach (oadv_rows($staff !== null && $staff !== '' ? 'a.staff_name = ?' : '1=1', $staff !== null && $staff !== '' ? [$staff] : []) as $a) {
        $open = in_array($a['st'], ['requested', 'finance', 'issued', 'partial'], true);
        if (!$open && (int)$a['id'] !== $current) continue;
        $out[(int)$a['id']] = $a['label'] . ' · ' . $a['staff_name'] . ' · ' . ($a['paid_date'] ? 'issued ' . rs($a['issued']) . ' · left ' . rs($a['out']) : 'not paid yet') . ' · ' . OADV_ST[$a['st']];
    }
    return $out;
}

/** One advance with its computed fields (or null). */
function oadv_one(int $id): ?array
{
    $r = oadv_rows('a.id = ?', [$id]);
    return $r[0] ?? null;
}

/** Open advance(s) of a person, for the "is this a settlement?" prompt. */
function oadv_open_of(?string $staff): array
{
    if (!$staff || !oadv_ready()) return [];
    return array_values(array_filter(oadv_rows('a.staff_name = ?', [$staff]), fn($a) => in_array($a['st'], ['issued', 'partial'], true)
        || (in_array($a['st'], ['finance', 'requested'], true) && ($a['adv_code'] !== null || $a['requested_amount'] !== null || $a['submission_date'] !== null))));
}

/** Breakdown lines of a claim. */
function oclaim_lines(int $claimId): array
{
    if (!$claimId || !oadv_ready()) return [];
    return rows('SELECT * FROM opex_claim_lines WHERE claim_id = ? ORDER BY sort_order, id', [$claimId]);
}

function oadv_chip(string $st): string
{
    return '<span class="chip ' . (OADV_TONE[$st] ?? '') . '">' . h(OADV_ST[$st] ?? $st) . '</span>';
}

/** After an advance or a claim changes: the old automatic % method for its person + head, then the code-linked settlement. */
function oadv_recalc(int $advId): void
{
    $a = row('SELECT id, staff_name, head_name, adv_code FROM opex_advances WHERE id = ?', [$advId]);
    if (!$a) return;
    recalc_opex_pair((string)$a['staff_name'], (string)$a['head_name']);
    if ($a['adv_code'] !== null || val('SELECT 1 FROM opex_claims WHERE advance_id = ? LIMIT 1', [$advId])) recalc_opex_adv($advId);
}
