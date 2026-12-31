<?php

namespace common\models\extendedmodels;

use Yii;
use yii\db\Query;
use common\models\basemodels\MemberPaymentItem;

/**
 * One fund for one period on a receipt.
 */
class ExtendedMemberPaymentItem extends MemberPaymentItem
{
    /** Who the line is paid for. Only "family" is used today; the others are ready for per-person payments. */
    const PAID_FOR_FAMILY = 'family';
    const PAID_FOR_MEMBER = 'member';
    const PAID_FOR_SPOUSE = 'spouse';

    /**
     * First already-paid line of the same family and fund that shares at least one day
     * with [$from, $to]. A family line clashes with every line; a member or spouse line
     * clashes with family lines and lines for the same person.
     *
     * @param string $from Y-m-d
     * @param string $to   Y-m-d
     * @return array|null period_from, period_to, receipt_no, payment_date of the clashing line
     */
    public static function findOverlap(int $institutionId, int $memberId, int $fundTypeId, string $from, string $to, string $paidFor = self::PAID_FOR_FAMILY): ?array
    {
        $query = (new Query())
            ->select(['i.period_from', 'i.period_to', 'p.receipt_no', 'p.payment_date'])
            ->from(['i' => static::tableName()])
            ->innerJoin(['p' => ExtendedMemberPayment::tableName()], 'p.id = i.payment_id')
            ->where([
                'i.institutionid' => $institutionId,
                'i.memberid' => $memberId,
                'i.fund_type_id' => $fundTypeId,
            ])
            ->andWhere(['<=', 'i.period_from', $to])
            ->andWhere(['>=', 'i.period_to', $from]);

        if ($paidFor !== self::PAID_FOR_FAMILY) {
            $query->andWhere(['i.paid_for' => [self::PAID_FOR_FAMILY, $paidFor]]);
        }

        $row = $query->orderBy(['i.period_from' => SORT_ASC])->limit(1)->one();
        return $row ?: null;
    }

    /**
     * Every paid period of a family, for the screen's live overlap hints.
     *
     * @return array[] fund_type_id, paid_for, period_from, period_to, receipt_no
     */
    public static function paidPeriods(int $institutionId, int $memberId): array
    {
        return (new Query())
            ->select(['i.fund_type_id', 'i.paid_for', 'i.period_from', 'i.period_to', 'p.receipt_no'])
            ->from(['i' => static::tableName()])
            ->innerJoin(['p' => ExtendedMemberPayment::tableName()], 'p.id = i.payment_id')
            ->where(['i.institutionid' => $institutionId, 'i.memberid' => $memberId])
            ->orderBy(['i.period_from' => SORT_ASC])
            ->all();
    }

    /**
     * Latest period end per fund for a family ("paid up to").
     *
     * @return array<int, string> fund_type_id => Y-m-d
     */
    public static function paidUpTo(int $institutionId, int $memberId): array
    {
        $rows = (new Query())
            ->select(['i.fund_type_id', 'paid_to' => 'MAX(i.period_to)'])
            ->from(['i' => static::tableName()])
            ->where(['i.institutionid' => $institutionId, 'i.memberid' => $memberId])
            ->groupBy('i.fund_type_id')
            ->all();
        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['fund_type_id']] = $row['paid_to'];
        }
        return $result;
    }

    /**
     * For the app: one line per active fund the family has paid, giving the period of its latest
     * payment, e.g. "Monthly subscription - Feb 2027 to Apr 2027", or "MF - Jan 2027" for one month.
     * Funds never paid are left out. Empty for staff and for churches with no funds set up.
     *
     * @param string|null $person self::PAID_FOR_MEMBER or self::PAID_FOR_SPOUSE (the logged-in person)
     * @return string[] in fund display order
     */
    public static function lastPaymentLines(int $institutionId, int $memberId, ?string $person = null): array
    {
        if (!ExtendedMemberPayment::findFamily($institutionId, $memberId)) {
            return []; // staff, or not a member of this church
        }
        $lines = [];
        foreach (static::latestPerFund($institutionId, $memberId, $person) as $row) {
            if ($row['line'] === null) {
                continue;
            }
            $from = date('M Y', strtotime($row['line']['period_from']));
            $to = date('M Y', strtotime($row['line']['period_to']));
            $lines[] = $row['fund']->name . ' - ' . ($from === $to ? $from : $from . ' to ' . $to);
        }
        return $lines;
    }

    /**
     * The latest line of each active fund for a family (used by lastPaymentLines()).
     * The latest line is the one that ends last, so its period_to is the
     * family's paid-up-to date; when two end on the same day, the newer payment wins. Two queries.
     *
     * @param string|null $person self::PAID_FOR_MEMBER or self::PAID_FOR_SPOUSE to also count that
     *                            person's own lines (per-person payments, not recorded yet)
     * @return array[] one row per active fund, in display order: 'fund' => ExtendedFundType,
     *                 'line' => array|null (period_from, period_to, frequency, amount, receipt_no, payment_date, payment_mode)
     */
    public static function latestPerFund(int $institutionId, int $memberId, ?string $person = null): array
    {
        $funds = ExtendedFundType::forInstitution($institutionId);
        if (!$funds) {
            return [];
        }
        $paidFor = [self::PAID_FOR_FAMILY];
        if ($person === self::PAID_FOR_MEMBER || $person === self::PAID_FOR_SPOUSE) {
            $paidFor[] = $person;
        }
        $lines = (new Query())
            ->select([
                'i.fund_type_id', 'i.period_from', 'i.period_to', 'i.frequency', 'i.amount',
                'p.receipt_no', 'p.payment_date', 'p.payment_mode',
            ])
            ->from(['i' => static::tableName()])
            ->innerJoin(['p' => ExtendedMemberPayment::tableName()], 'p.id = i.payment_id')
            ->where([
                'i.institutionid' => $institutionId,
                'i.memberid' => $memberId,
                'i.fund_type_id' => array_map(function ($fund) { return (int) $fund->id; }, $funds),
                'i.paid_for' => $paidFor,
            ])
            ->orderBy(['i.period_to' => SORT_DESC, 'p.payment_date' => SORT_DESC, 'i.id' => SORT_DESC])
            ->all();

        $latest = [];
        foreach ($lines as $line) {
            $latest[(int) $line['fund_type_id']] ??= $line; // first row per fund is the latest
        }
        $rows = [];
        foreach ($funds as $fund) {
            $rows[] = ['fund' => $fund, 'line' => $latest[(int) $fund->id] ?? null];
        }
        return $rows;
    }

    /**
     * "Paid up to" for every family of a church in one query (members export).
     *
     * @return array<int, array<int, string>> memberid => [fund_type_id => Y-m-d]
     */
    public static function paidUpToMap(int $institutionId): array
    {
        $rows = (new Query())
            ->select(['i.memberid', 'i.fund_type_id', 'paid_to' => 'MAX(i.period_to)'])
            ->from(['i' => static::tableName()])
            ->where(['i.institutionid' => $institutionId])
            ->groupBy(['i.memberid', 'i.fund_type_id'])
            ->all();
        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['memberid']][(int) $row['fund_type_id']] = $row['paid_to'];
        }
        return $result;
    }
}
