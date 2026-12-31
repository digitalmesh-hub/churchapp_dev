<?php

namespace common\models\extendedmodels;

use Yii;
use DateTimeImmutable;
use yii\db\Expression;
use yii\db\Query;
use common\enums\PaymentFrequency;
use common\enums\PaymentMode;
use common\models\basemodels\MemberPayment;

/**
 * One receipt: a family's payment that covers one or more funds, each for a period.
 * Saved payments are not edited or deleted in this release.
 */
class ExtendedMemberPayment extends MemberPayment
{
    /** Most fund lines allowed on one receipt. */
    const MAX_LINES = 10;
    /** Earliest year the period pickers allow. */
    const MIN_YEAR = 2000;

    /**
     * Families matching a name (member or spouse) or membership number, for the search page.
     *
     * @return array[] memberid, memberno, member_name, family_name, zone
     */
    public static function searchMembers(int $institutionId, string $term, int $limit = 15): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return [];
        }
        $memberName = new Expression("CONCAT_WS(' ', m.firstName, NULLIF(m.middleName, ''), m.lastName)");
        $spouseName = new Expression("CONCAT_WS(' ', m.spouse_firstName, NULLIF(m.spouse_middleName, ''), m.spouse_lastName)");

        $rows = (new Query())
            ->select([
                'm.memberid', 'm.memberno',
                'member_name' => $memberName,
                'spouse_name' => $spouseName,
                'zone' => 'z.description',
            ])
            ->from(['m' => 'member'])
            ->leftJoin(['z' => 'zone'], 'z.zoneid = m.zone_id')
            ->where(['m.institutionid' => $institutionId])
            ->andWhere(['or', ['m.membertype' => 0], ['m.membertype' => null]])
            ->andWhere(['or',
                ['like', 'm.memberno', $term],
                ['like', $memberName, $term],
                ['like', $spouseName, $term],
            ])
            ->orderBy(new Expression('(m.memberno = :exact) DESC, m.firstName, m.lastName', [':exact' => $term]))
            ->limit($limit)
            ->all();

        return array_map(function ($row) {
            $spouse = trim((string) $row['spouse_name']);
            return [
                'memberid' => (int) $row['memberid'],
                'memberno' => $row['memberno'],
                'member_name' => trim($row['member_name']),
                'family_name' => trim($row['member_name']) . ($spouse !== '' ? ' & ' . $spouse : ''),
                'zone' => $row['zone'] ?? '',
            ];
        }, $rows);
    }

    /**
     * The family shown at the top of the member payments page, or null if the
     * member is not a member (not staff) of this church.
     */
    public static function findFamily(int $institutionId, int $memberId): ?ExtendedMember
    {
        return ExtendedMember::find()
            ->where(['memberid' => $memberId, 'institutionid' => $institutionId])
            ->andWhere(['or', ['membertype' => 0], ['membertype' => null]])
            ->with('zone')
            ->one();
    }

    /**
     * Validates and saves a receipt with its lines in one transaction.
     *
     * $data keys: payment_date (d F Y or Y-m-d), payment_mode, receipt_no, reference_no, remarks,
     * lines => [[fund_type_id, frequency, year, month, amount], ...]
     *
     * @return array ['success' => true, 'payment' => static] or ['success' => false, 'errors' => string[]]
     */
    public static function record(int $institutionId, int $memberId, ?int $userId, array $data): array
    {
        $errors = [];

        if (!static::findFamily($institutionId, $memberId)) {
            return ['success' => false, 'errors' => ['Member not found.']];
        }

        // ---- receipt header
        $paymentDate = static::parseDate($data['payment_date'] ?? '');
        if (!$paymentDate) {
            $errors[] = 'Enter a valid payment date.';
        } elseif ($paymentDate >= new DateTimeImmutable('tomorrow')) {
            $errors[] = 'Payment date cannot be in the future.';
        }

        $mode = PaymentMode::tryFrom((string) ($data['payment_mode'] ?? ''));
        if (!$mode) {
            $errors[] = 'Select the payment mode.';
        }

        $receiptNo = trim((string) ($data['receipt_no'] ?? ''));
        $referenceNo = trim((string) ($data['reference_no'] ?? ''));
        $remarks = trim((string) ($data['remarks'] ?? ''));
        if (mb_strlen($receiptNo) > 50) {
            $errors[] = 'Receipt no. can be at most 50 characters.';
        }
        if (mb_strlen($referenceNo) > 100) {
            $errors[] = 'Reference can be at most 100 characters.';
        }
        if (mb_strlen($remarks) > 255) {
            $errors[] = 'Remarks can be at most 255 characters.';
        }
        if ($receiptNo !== '' && static::find()->where(['institutionid' => $institutionId, 'receipt_no' => $receiptNo])->exists()) {
            $errors[] = 'Receipt ' . $receiptNo . ' already exists.';
        }

        // ---- lines
        $rawLines = is_array($data['lines'] ?? null) ? array_values($data['lines']) : [];
        if (!$rawLines) {
            $errors[] = 'Add at least one fund.';
        } elseif (count($rawLines) > self::MAX_LINES) {
            $errors[] = 'A receipt can have at most ' . self::MAX_LINES . ' funds.';
            $rawLines = [];
        }

        $funds = [];
        foreach (ExtendedFundType::forInstitution($institutionId) as $fund) {
            $funds[(int) $fund->id] = $fund;
        }
        $maxYear = (int) date('Y') + 2;
        $lines = [];
        foreach ($rawLines as $index => $raw) {
            $n = 'Line ' . ($index + 1) . ': ';
            $fund = $funds[(int) ($raw['fund_type_id'] ?? 0)] ?? null;
            $frequency = PaymentFrequency::tryFrom((string) ($raw['frequency'] ?? ''));
            $year = filter_var($raw['year'] ?? null, FILTER_VALIDATE_INT);
            $month = filter_var($raw['month'] ?? null, FILTER_VALIDATE_INT);
            $amount = $raw['amount'] ?? '';

            if (!$fund) {
                $errors[] = $n . 'select a fund.';
                continue;
            }
            if (!$frequency) {
                $errors[] = $n . 'select the frequency.';
                continue;
            }
            if ($year === false || $year < self::MIN_YEAR || $year > $maxYear) {
                $errors[] = $n . 'select a valid year.';
                continue;
            }
            if ($frequency->fixedStartMonth() === null && ($month === false || $month < 1 || $month > 12)) {
                $errors[] = $n . 'select the start month.';
                continue;
            }
            if (!is_numeric($amount) || (float) $amount <= 0 || (float) $amount > 99999999.99) {
                $errors[] = $n . 'enter an amount greater than zero.';
                continue;
            }
            [$from, $to] = $frequency->period($year, $month ?: 1);
            $lines[] = [
                'label' => $n,
                'fund' => $fund,
                'frequency' => $frequency,
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
                'amount' => round((float) $amount, 2),
            ];
        }

        // Lines on the same receipt must not overlap each other for the same fund.
        foreach ($lines as $i => $a) {
            foreach ($lines as $j => $b) {
                if ($j > $i && (int) $a['fund']->id === (int) $b['fund']->id && $a['from'] <= $b['to'] && $a['to'] >= $b['from']) {
                    $errors[] = $b['label'] . $b['fund']->code . ' ' . static::periodLabel($b['from'], $b['to']) . ' overlaps line ' . ($i + 1) . ' on this receipt.';
                }
            }
        }

        if ($errors) {
            return ['success' => false, 'errors' => array_values(array_unique($errors))];
        }

        // ---- save; lock the family row so two people saving at once can't both pass the overlap check
        $db = Yii::$app->db;
        $transaction = $db->beginTransaction();
        try {
            $db->createCommand('SELECT memberid FROM member WHERE memberid = :id FOR UPDATE', [':id' => $memberId])->queryScalar();

            foreach ($lines as $line) {
                $clash = ExtendedMemberPaymentItem::findOverlap($institutionId, $memberId, (int) $line['fund']->id, $line['from'], $line['to']);
                if ($clash) {
                    $errors[] = $line['label'] . $line['fund']->code . ' ' . static::periodLabel($line['from'], $line['to'])
                        . ' overlaps ' . static::periodLabel($clash['period_from'], $clash['period_to']) . ' already paid'
                        . ($clash['receipt_no'] !== null && $clash['receipt_no'] !== '' ? ' (receipt ' . $clash['receipt_no'] . ')' : '') . '.';
                }
            }
            if ($errors) {
                $transaction->rollBack();
                return ['success' => false, 'errors' => $errors];
            }

            $payment = new static();
            $payment->institutionid = $institutionId;
            $payment->memberid = $memberId;
            $payment->receipt_no = $receiptNo !== '' ? $receiptNo : null;
            $payment->payment_date = $paymentDate->format('Y-m-d');
            $payment->payment_mode = $mode->value;
            $payment->reference_no = $referenceNo !== '' ? $referenceNo : null;
            $payment->remarks = $remarks !== '' ? $remarks : null;
            $payment->total_amount = array_sum(array_column($lines, 'amount'));
            $payment->created_by = $userId;
            $payment->save(false);

            foreach ($lines as $line) {
                $item = new ExtendedMemberPaymentItem();
                $item->payment_id = $payment->id;
                $item->institutionid = $institutionId;
                $item->memberid = $memberId;
                $item->fund_type_id = $line['fund']->id;
                $item->frequency = $line['frequency']->value;
                $item->paid_for = ExtendedMemberPaymentItem::PAID_FOR_FAMILY;
                $item->period_from = $line['from'];
                $item->period_to = $line['to'];
                $item->amount = $line['amount'];
                $item->save(false);
            }

            $transaction->commit();
            return ['success' => true, 'payment' => $payment];
        } catch (\yii\db\IntegrityException $e) {
            $transaction->rollBack();
            if ($receiptNo !== '' && stripos($e->getMessage(), 'uq_member_payment_receipt') !== false) {
                return ['success' => false, 'errors' => ['Receipt ' . $receiptNo . ' already exists.']];
            }
            Yii::error('Saving member payment failed: ' . $e->getMessage(), __METHOD__);
            return ['success' => false, 'errors' => ['Could not save the payment. Please try again.']];
        } catch (\Throwable $e) {
            $transaction->rollBack();
            Yii::error('Saving member payment failed: ' . $e->getMessage(), __METHOD__);
            return ['success' => false, 'errors' => ['Could not save the payment. Please try again.']];
        }
    }

    /**
     * Payment history of a family, newest first, one row per fund line.
     *
     * @return array[]
     */
    public static function history(int $institutionId, int $memberId): array
    {
        return (new Query())
            ->select([
                'p.id', 'p.receipt_no', 'p.payment_date', 'p.payment_mode', 'p.reference_no', 'p.remarks',
                'fund_code' => 'f.code', 'i.frequency', 'i.period_from', 'i.period_to', 'i.amount',
            ])
            ->from(['i' => ExtendedMemberPaymentItem::tableName()])
            ->innerJoin(['p' => static::tableName()], 'p.id = i.payment_id')
            ->innerJoin(['f' => ExtendedFundType::tableName()], 'f.id = i.fund_type_id')
            ->where(['i.institutionid' => $institutionId, 'i.memberid' => $memberId])
            ->orderBy(['p.payment_date' => SORT_DESC, 'p.id' => SORT_DESC, 'f.sort_order' => SORT_ASC])
            ->all();
    }

    /**
     * Payment register: one row per fund line, filtered. Filter keys (all optional):
     * date_from, date_to (Y-m-d, on payment date), fund_type_id, zone_id, payment_mode.
     */
    public static function registerQuery(int $institutionId, array $filters): Query
    {
        $query = (new Query())
            ->select([
                'p.payment_date', 'p.receipt_no', 'm.memberno',
                'member_name' => new Expression("CONCAT_WS(' ', m.firstName, NULLIF(m.middleName, ''), m.lastName)"),
                'zone' => 'z.description',
                'fund_code' => 'f.code', 'i.fund_type_id', 'i.frequency', 'i.period_from', 'i.period_to', 'i.amount',
                'p.payment_mode', 'p.reference_no', 'p.remarks',
            ])
            ->from(['i' => ExtendedMemberPaymentItem::tableName()])
            ->innerJoin(['p' => static::tableName()], 'p.id = i.payment_id')
            ->innerJoin(['f' => ExtendedFundType::tableName()], 'f.id = i.fund_type_id')
            ->innerJoin(['m' => 'member'], 'm.memberid = i.memberid')
            ->leftJoin(['z' => 'zone'], 'z.zoneid = m.zone_id')
            ->where(['i.institutionid' => $institutionId]);

        if (!empty($filters['date_from'])) {
            $query->andWhere(['>=', 'p.payment_date', $filters['date_from']]);
        }
        if (!empty($filters['date_to'])) {
            $query->andWhere(['<=', 'p.payment_date', $filters['date_to']]);
        }
        if (!empty($filters['fund_type_id'])) {
            $query->andWhere(['i.fund_type_id' => (int) $filters['fund_type_id']]);
        }
        if (!empty($filters['zone_id'])) {
            $query->andWhere(['m.zone_id' => (int) $filters['zone_id']]);
        }
        if (!empty($filters['payment_mode'])) {
            $query->andWhere(['p.payment_mode' => (string) $filters['payment_mode']]);
        }
        return $query->orderBy(['p.payment_date' => SORT_ASC, 'p.id' => SORT_ASC, 'f.sort_order' => SORT_ASC]);
    }

    /** Parses "15 December 2026", "15-12-2026" or "2026-12-15"; null when invalid. */
    public static function parseDate(string $value): ?DateTimeImmutable
    {
        $value = trim($value);
        foreach (['!d F Y', '!d-m-Y', '!Y-m-d'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            if ($date && $date->format(ltrim($format, '!')) === $value) {
                return $date;
            }
        }
        return null;
    }

    /** "Apr 2026 – Mar 2027", or "Apr 2026" for a single month. */
    public static function periodLabel(string $from, string $to): string
    {
        $a = date('M Y', strtotime($from));
        $b = date('M Y', strtotime($to));
        return $a === $b ? $a : $a . ' – ' . $b;
    }

    /** Longest month range the dues report accepts. */
    const DUES_MAX_MONTHS = 36;

    /**
     * Families with unpaid months for one fund in a month range (dues report).
     *
     * A month counts as paid when a family line of that fund covers any day of it. Families who
     * joined during the range (membersince) owe only from their joining month. Families whose
     * member and spouse are both inactive, and staff, are left out.
     *
     * @param DateTimeImmutable $from first day of the first month
     * @param DateTimeImmutable $to   first day of the last month
     * @return array[] sorted by zone, then membership no.; only families with at least one unpaid month
     */
    public static function duesReport(int $institutionId, ExtendedFundType $fund, DateTimeImmutable $from, DateTimeImmutable $to, ?int $zoneId = null): array
    {
        $months = [];
        for ($m = $from; $m <= $to; $m = $m->modify('first day of next month')) {
            $months[] = $m->format('Y-m');
        }
        if (!$months) {
            return [];
        }
        $rangeEnd = $to->modify('last day of this month')->format('Y-m-d');

        $memberName = new Expression("CONCAT_WS(' ', m.firstName, NULLIF(m.middleName, ''), m.lastName)");
        $spouseName = new Expression("CONCAT_WS(' ', NULLIF(m.spouse_firstName, ''), NULLIF(m.spouse_middleName, ''), NULLIF(m.spouse_lastName, ''))");
        $families = (new Query())
            ->select([
                'm.memberid', 'm.memberno', 'm.head_of_family', 'm.membersince',
                'member_name' => $memberName, 'spouse_name' => $spouseName,
                'm.member_mobile1', 'm.member_mobile1_countrycode', 'm.spouse_mobile1', 'm.spouse_mobile1_countrycode',
                'zone' => 'z.description',
            ])
            ->from(['m' => 'member'])
            ->leftJoin(['z' => 'zone'], 'z.zoneid = m.zone_id')
            ->where(['m.institutionid' => $institutionId])
            ->andWhere(['or', ['m.membertype' => 0], ['m.membertype' => null]])
            // active_spouse defaults to 1 even without a spouse, so also require a spouse name
            ->andWhere(['or', ['m.active' => 1], ['and', ['m.active_spouse' => 1], ['<>', new Expression("COALESCE(m.spouse_firstName, '')"), '']]])
            ->andFilterWhere(['m.zone_id' => $zoneId])
            ->all();
        if (!$families) {
            return [];
        }

        // Paid months per family inside the range
        $lines = (new Query())
            ->select(['memberid', 'period_from', 'period_to'])
            ->from(ExtendedMemberPaymentItem::tableName())
            ->where([
                'institutionid' => $institutionId,
                'fund_type_id' => $fund->id,
                'paid_for' => ExtendedMemberPaymentItem::PAID_FOR_FAMILY,
            ])
            ->andWhere(['<=', 'period_from', $rangeEnd])
            ->andWhere(['>=', 'period_to', $from->format('Y-m-d')])
            ->all();
        $paid = [];
        foreach ($lines as $line) {
            $m = (new DateTimeImmutable($line['period_from']))->modify('first day of this month');
            $last = (new DateTimeImmutable($line['period_to']))->format('Y-m');
            for (; $m->format('Y-m') <= $last; $m = $m->modify('first day of next month')) {
                $paid[(int) $line['memberid']][$m->format('Y-m')] = true;
            }
        }

        // Paid up to (any time, not only inside the range)
        $paidUpTo = (new Query())
            ->select(['paid_to' => 'MAX(period_to)']) // column() takes the first selected column as the value and adds memberid itself
            ->from(ExtendedMemberPaymentItem::tableName())
            ->where(['institutionid' => $institutionId, 'fund_type_id' => $fund->id, 'paid_for' => ExtendedMemberPaymentItem::PAID_FOR_FAMILY])
            ->groupBy('memberid')
            ->indexBy('memberid')
            ->column();

        $rate = $fund->monthly_rate !== null && $fund->monthly_rate !== '' ? (float) $fund->monthly_rate : null;
        $rows = [];
        foreach ($families as $f) {
            $id = (int) $f['memberid'];
            $joined = !empty($f['membersince']) && strtotime($f['membersince']) ? date('Y-m', strtotime($f['membersince'])) : null;
            $unpaid = [];
            foreach ($months as $month) {
                if (($joined === null || $month >= $joined) && empty($paid[$id][$month])) {
                    $unpaid[] = $month;
                }
            }
            if (!$unpaid) {
                continue;
            }
            $member = trim((string) $f['member_name']);
            $spouse = trim((string) $f['spouse_name']);
            $hofIsSpouse = $f['head_of_family'] === 's' && $spouse !== '';
            $phone = $hofIsSpouse
                ? ($f['spouse_mobile1'] ? $f['spouse_mobile1_countrycode'] . $f['spouse_mobile1'] : '')
                : ($f['member_mobile1'] ? $f['member_mobile1_countrycode'] . $f['member_mobile1'] : '');
            $rows[] = [
                'memberid' => $id,
                'memberno' => $f['memberno'],
                'hof_name' => $hofIsSpouse ? $spouse : $member,
                'family_name' => $member . ($spouse !== '' ? ' & ' . $spouse : ''),
                'zone' => (string) $f['zone'],
                'phone' => (string) $phone,
                'paid_up_to' => $paidUpTo[$id] ?? null,
                'unpaid_count' => count($unpaid),
                'unpaid_label' => self::monthRangesLabel($unpaid),
                'amount_due' => $rate !== null ? round($rate * count($unpaid), 2) : null,
            ];
        }
        usort($rows, function ($a, $b) {
            // zone A–Z with "no zone" last, then membership no. in natural order (RM-2 before RM-10)
            return [$a['zone'] === '' ? 1 : 0, mb_strtolower($a['zone'])] <=> [$b['zone'] === '' ? 1 : 0, mb_strtolower($b['zone'])]
                ?: strnatcasecmp((string) $a['memberno'], (string) $b['memberno']);
        });
        return $rows;
    }

    /**
     * Joins consecutive months into ranges: ['2026-04','2026-05','2026-06','2026-09'] => "Apr 2026 – Jun 2026, Sep 2026".
     *
     * @param string[] $months sorted Y-m values
     */
    public static function monthRangesLabel(array $months): string
    {
        $parts = [];
        $start = $prev = null;
        foreach ($months as $month) {
            if ($prev !== null && (new DateTimeImmutable($prev . '-01'))->modify('+1 month')->format('Y-m') === $month) {
                $prev = $month;
                continue;
            }
            if ($start !== null) {
                $parts[] = self::periodLabel($start . '-01', $prev . '-01');
            }
            $start = $prev = $month;
        }
        if ($start !== null) {
            $parts[] = self::periodLabel($start . '-01', $prev . '-01');
        }
        return implode(', ', $parts);
    }
}
