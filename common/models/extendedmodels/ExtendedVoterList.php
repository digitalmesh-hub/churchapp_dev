<?php

namespace common\models\extendedmodels;

use Yii;
use DateTimeImmutable;
use yii\db\IntegrityException;
use yii\db\Query;
use common\models\basemodels\VoterList;

/**
 * Voter lists for AGM and elections: one list per church per as-on date.
 *
 * Who is a voter on as-on date D (rules are stored on the list when it is first created):
 * - the member and the spouse, one row each; dependants and staff never;
 * - the age person (see age_basis) is min_age or older ON D: 'member' = member's DOB decides for both,
 *   'hof' = head of family's DOB decides for both, 'each' = each person's own DOB;
 * - the voting fund (MS) is paid for D's month (a family line, or later the person's own line);
 * - the person is active and has no expiry date on or before D;
 * - the person is not already in this date's list (each export adds only new voters).
 * Lists for different dates are independent.
 */
class ExtendedVoterList extends VoterList
{
    const AGE_BASIS_MEMBER = 'member';
    const AGE_BASIS_HOF = 'hof';
    const AGE_BASIS_EACH = 'each';

    /** Rules used when a list is created. Change these (or store per church) if the church changes the rule. */
    const DEFAULT_MIN_AGE = 21;
    const DEFAULT_AGE_BASIS = self::AGE_BASIS_MEMBER;

    const MIN_YEAR = 2000;

    public static function forDate(int $institutionId, DateTimeImmutable $asOn): ?self
    {
        return static::findOne(['institutionid' => $institutionId, 'as_on_date' => $asOn->format('Y-m-d')]);
    }

    /** The fund that must be paid to vote: the first active fund marked required_for_voting. */
    public static function votingFund(int $institutionId): ?ExtendedFundType
    {
        return ExtendedFundType::find()
            ->where(['institutionid' => $institutionId, 'required_for_voting' => 1, 'active' => 1])
            ->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC])
            ->one();
    }

    /**
     * Lists of a church, newest as-on date first, with batch and voter counts.
     *
     * @return array[]
     */
    public static function overview(int $institutionId): array
    {
        return (new Query())
            ->select([
                'l.id', 'l.as_on_date', 'l.title', 'l.created_at',
                'batches' => '(SELECT COUNT(*) FROM voter_list_batch b WHERE b.voter_list_id = l.id)',
                'voters' => "(SELECT COUNT(*) FROM voter_list_entry e WHERE e.voter_list_id = l.id AND e.status = 'included')",
                'last_export' => '(SELECT MAX(b.generated_at) FROM voter_list_batch b WHERE b.voter_list_id = l.id)',
            ])
            ->from(['l' => static::tableName()])
            ->where(['l.institutionid' => $institutionId])
            ->orderBy(['l.as_on_date' => SORT_DESC])
            ->all();
    }

    /**
     * Rules for a date: the stored ones when the list exists, otherwise today's defaults.
     *
     * @return array ['min_age' => int, 'age_basis' => string, 'fund' => ExtendedFundType|null]
     */
    public static function rulesFor(int $institutionId, ?self $list): array
    {
        if ($list) {
            return [
                'min_age' => (int) $list->min_age,
                'age_basis' => $list->age_basis,
                'fund' => $list->fund_type_id ? ExtendedFundType::findOne(['id' => $list->fund_type_id, 'institutionid' => $institutionId]) : null,
            ];
        }
        return ['min_age' => self::DEFAULT_MIN_AGE, 'age_basis' => self::DEFAULT_AGE_BASIS, 'fund' => static::votingFund($institutionId)];
    }

    /** "memberid:m" keys of everyone already in a list (included or withdrawn). */
    public static function existingKeys(int $listId): array
    {
        $rows = (new Query())->select(['memberid', 'person_type'])->from('voter_list_entry')->where(['voter_list_id' => $listId])->all();
        $keys = [];
        foreach ($rows as $row) {
            $keys[$row['memberid'] . ':' . $row['person_type']] = true;
        }
        return $keys;
    }

    /**
     * Checks every member and spouse of the church for as-on date D.
     *
     * @param array $skip "memberid:m" keys to leave out entirely (already in the list)
     * @return array ['eligible' => person[], 'excluded' => person[]], both sorted by zone, membership no., member before spouse.
     *               person = memberid, person_type, person_label, name, memberno, zone, dob, age, address, reasons[]
     */
    public static function evaluate(int $institutionId, DateTimeImmutable $asOn, int $minAge, string $ageBasis, ?ExtendedFundType $fund, array $skip = []): array
    {
        $memberSchema = Yii::$app->db->getTableSchema('member');
        $hasExpiry = $memberSchema !== null && $memberSchema->getColumn('member_expiry_date') !== null;

        $select = [
            'm.memberid', 'm.memberno', 'm.head_of_family', 'm.active', 'm.active_spouse',
            'm.firstName', 'm.middleName', 'm.lastName', 'm.spouse_firstName', 'm.spouse_middleName', 'm.spouse_lastName',
            'm.member_dob', 'm.spouse_dob',
            'm.residence_address1', 'm.residence_address2', 'm.residence_address3', 'm.residence_district', 'm.residence_state', 'm.residence_pincode',
            'zone' => 'z.description', 'member_title' => 'tm.Description', 'spouse_title' => 'ts.Description',
        ];
        if ($hasExpiry) {
            $select[] = 'm.member_expiry_date';
            $select[] = 'm.spouse_expiry_date';
        }
        $families = (new Query())
            ->select($select)
            ->from(['m' => 'member'])
            ->leftJoin(['z' => 'zone'], 'z.zoneid = m.zone_id')
            ->leftJoin(['tm' => 'title'], 'tm.TitleId = m.membertitle')
            ->leftJoin(['ts' => 'title'], 'ts.TitleId = m.spousetitle')
            ->where(['m.institutionid' => $institutionId])
            ->andWhere(['or', ['m.membertype' => 0], ['m.membertype' => null]])
            ->all();

        // Who has paid the voting fund for D's month
        $paid = [];
        $monthLabel = $asOn->format('M Y');
        if ($fund) {
            $lines = (new Query())
                ->select(['memberid', 'paid_for'])
                ->from(ExtendedMemberPaymentItem::tableName())
                ->where(['institutionid' => $institutionId, 'fund_type_id' => $fund->id])
                ->andWhere(['<=', 'period_from', $asOn->modify('last day of this month')->format('Y-m-d')])
                ->andWhere(['>=', 'period_to', $asOn->modify('first day of this month')->format('Y-m-d')])
                ->all();
            foreach ($lines as $line) {
                $id = (int) $line['memberid'];
                if ($line['paid_for'] === ExtendedMemberPaymentItem::PAID_FOR_FAMILY || $line['paid_for'] === ExtendedMemberPaymentItem::PAID_FOR_MEMBER) {
                    $paid[$id . ':m'] = true;
                }
                if ($line['paid_for'] === ExtendedMemberPaymentItem::PAID_FOR_FAMILY || $line['paid_for'] === ExtendedMemberPaymentItem::PAID_FOR_SPOUSE) {
                    $paid[$id . ':s'] = true;
                }
            }
        }

        $dateLabel = $asOn->format('d M Y');
        $eligible = [];
        $excluded = [];
        foreach ($families as $f) {
            $id = (int) $f['memberid'];
            $hasSpouse = trim((string) $f['spouse_firstName']) !== '';
            $address = implode(', ', array_filter(array_map('trim', [
                (string) $f['residence_address1'], (string) $f['residence_address2'], (string) $f['residence_address3'],
                (string) $f['residence_district'], (string) $f['residence_state'], (string) $f['residence_pincode'],
            ]), 'strlen'));
            $people = [
                'm' => [
                    'name' => self::fullName($f['member_title'], $f['firstName'], $f['middleName'], $f['lastName']),
                    'dob' => self::dateOnly($f['member_dob']),
                    'active' => (int) $f['active'] === 1,
                    'expiry' => $hasExpiry ? self::dateOnly($f['member_expiry_date']) : null,
                ],
            ];
            if ($hasSpouse) {
                $people['s'] = [
                    'name' => self::fullName($f['spouse_title'], $f['spouse_firstName'], $f['spouse_middleName'], $f['spouse_lastName']),
                    'dob' => self::dateOnly($f['spouse_dob']),
                    'active' => (int) $f['active_spouse'] === 1,
                    'expiry' => $hasExpiry ? self::dateOnly($f['spouse_expiry_date']) : null,
                ];
            }
            // Whose age decides for each person
            $hof = ($f['head_of_family'] === 's' && $hasSpouse) ? 's' : 'm';
            foreach ($people as $type => $p) {
                if (isset($skip[$id . ':' . $type])) {
                    continue;
                }
                $ageOf = $ageBasis === self::AGE_BASIS_EACH ? $type : ($ageBasis === self::AGE_BASIS_HOF ? $hof : 'm');
                $reasons = [];
                if (!$p['active']) {
                    $reasons[] = 'Inactive';
                }
                if ($p['expiry'] !== null && $p['expiry'] <= $asOn->format('Y-m-d')) {
                    $reasons[] = 'Expired on ' . date('d M Y', strtotime($p['expiry']));
                }
                $ageDob = $people[$ageOf]['dob'];
                $whose = $ageOf === $type ? '' : ($ageBasis === self::AGE_BASIS_HOF ? 'Head of family' : 'Member');
                if ($ageDob === null) {
                    $reasons[] = $whose === '' ? 'Date of birth missing' : $whose . "'s date of birth missing";
                } else {
                    $age = self::ageOn($ageDob, $asOn);
                    if ($age < $minAge) {
                        $reasons[] = ($whose === '' ? 'Under ' : $whose . ' under ') . $minAge . ' on ' . $dateLabel . ' (age ' . max(0, $age) . ')';
                    }
                }
                if ($fund && empty($paid[$id . ':' . $type])) {
                    $reasons[] = $fund->code . ' not paid for ' . $monthLabel;
                }
                $person = [
                    'memberid' => $id,
                    'person_type' => $type,
                    'person_label' => $type === 'm' ? 'Member' : 'Spouse',
                    'name' => $p['name'],
                    'memberno' => (string) $f['memberno'],
                    'zone' => (string) $f['zone'],
                    'dob' => $p['dob'],
                    'age' => $p['dob'] !== null ? max(0, self::ageOn($p['dob'], $asOn)) : null,
                    'address' => mb_substr($address, 0, 500),
                    'reasons' => $reasons,
                ];
                if ($reasons) {
                    $excluded[] = $person;
                } else {
                    $eligible[] = $person;
                }
            }
        }
        usort($eligible, [self::class, 'comparePeople']);
        usort($excluded, [self::class, 'comparePeople']);
        return ['eligible' => $eligible, 'excluded' => $excluded];
    }

    /**
     * Exports the voters for as-on date D who are not in that date's list yet, as the list's next batch.
     * Creates the list (with today's rules) on the first export for D.
     *
     * @return array success, message, list (self|null), batch (ExtendedVoterListBatch|null), count
     */
    public static function createBatch(int $institutionId, DateTimeImmutable $asOn, string $title, ?int $userId): array
    {
        $db = Yii::$app->db;
        $date = $asOn->format('Y-m-d');
        $transaction = $db->beginTransaction();
        try {
            $listId = $db->createCommand('SELECT id FROM voter_list WHERE institutionid = :i AND as_on_date = :d FOR UPDATE')
                ->bindValues([':i' => $institutionId, ':d' => $date])->queryScalar();
            if (!$listId) {
                $fund = static::votingFund($institutionId);
                if (!$fund) {
                    $transaction->rollBack();
                    return ['success' => false, 'message' => 'No fund is marked "required for voting". Set one under Payments → Fund Types first.', 'list' => null, 'batch' => null, 'count' => 0];
                }
                $list = new static([
                    'institutionid' => $institutionId,
                    'as_on_date' => $date,
                    'min_age' => self::DEFAULT_MIN_AGE,
                    'age_basis' => self::DEFAULT_AGE_BASIS,
                    'fund_type_id' => $fund->id,
                    'title' => $title !== '' ? mb_substr($title, 0, 150) : null,
                    'created_by' => $userId,
                ]);
                $list->save(false);
                $listId = $list->id;
            }
            $list = static::findOne($listId);
            if ($title !== '' && (string) $list->title === '') {
                $list->title = mb_substr($title, 0, 150);
                $list->save(false, ['title']);
            }

            $rules = static::rulesFor($institutionId, $list);
            $result = static::evaluate($institutionId, $asOn, $rules['min_age'], $rules['age_basis'], $rules['fund'], static::existingKeys($listId));
            $voters = $result['eligible'];
            if (!$voters) {
                $transaction->rollBack(); // also drops a list created just now
                return ['success' => true, 'message' => 'No new voters for ' . $asOn->format('d M Y') . ': everyone eligible is already in this list.', 'list' => static::forDate($institutionId, $asOn), 'batch' => null, 'count' => 0];
            }

            $batchNo = 1 + (int) (new Query())->from('voter_list_batch')->where(['voter_list_id' => $listId])->max('batch_no');
            $serial = (int) (new Query())->from('voter_list_entry')->where(['voter_list_id' => $listId])->max('serial_no');
            $batch = new ExtendedVoterListBatch([
                'voter_list_id' => $listId,
                'institutionid' => $institutionId,
                'batch_no' => $batchNo,
                'voter_count' => count($voters),
                'generated_by' => $userId,
            ]);
            $batch->save(false);

            $rows = [];
            foreach ($voters as $v) {
                $rows[] = [
                    $listId, $batch->id, $institutionId, $v['memberid'], $v['person_type'], ++$serial,
                    mb_substr($v['name'], 0, 200), $v['memberno'], $v['zone'] !== '' ? mb_substr($v['zone'], 0, 255) : null,
                    $v['dob'], $v['age'], $v['address'] !== '' ? $v['address'] : null, ExtendedVoterListEntry::STATUS_INCLUDED,
                ];
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                $db->createCommand()->batchInsert('voter_list_entry', [
                    'voter_list_id', 'batch_id', 'institutionid', 'memberid', 'person_type', 'serial_no',
                    'voter_name', 'memberno', 'zone_name', 'dob', 'age_on_date', 'address', 'status',
                ], $chunk)->execute();
            }
            $transaction->commit();
            $first = $serial - count($voters) + 1;
            return [
                'success' => true,
                'message' => 'Batch ' . $batchNo . ': ' . count($voters) . ' new voter' . (count($voters) === 1 ? '' : 's') . ' (serials ' . $first . '–' . $serial . ').',
                'list' => $list,
                'batch' => $batch,
                'count' => count($voters),
            ];
        } catch (\yii\db\Exception $e) {
            $transaction->rollBack();
            // duplicate key (IntegrityException), deadlock (1213) or lock wait timeout (1205): two exports at once
            $code = (int) ($e->errorInfo[1] ?? 0);
            if ($e instanceof IntegrityException || in_array($code, [1205, 1213], true)) {
                Yii::warning('Voter list batch clash: ' . $e->getMessage(), __METHOD__);
                return ['success' => false, 'message' => 'Someone else exported this date at the same moment. Please try again.', 'list' => null, 'batch' => null, 'count' => 0];
            }
            throw $e;
        } catch (\Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    /** Full years between $dob (Y-m-d) and $asOn: 21 on the 21st birthday itself. */
    public static function ageOn(string $dob, DateTimeImmutable $asOn): int
    {
        $birth = new DateTimeImmutable($dob);
        $age = (int) $asOn->format('Y') - (int) $birth->format('Y');
        if ($asOn->format('md') < $birth->format('md')) {
            $age--;
        }
        return $age;
    }

    /** Plain-English description of a list's rules, for screens and exports. */
    public static function rulesLabel(array $rules, DateTimeImmutable $asOn): string
    {
        $who = [
            self::AGE_BASIS_MEMBER => "member's date of birth (the spouse follows the member)",
            self::AGE_BASIS_HOF => "head of family's date of birth (the other person follows)",
            self::AGE_BASIS_EACH => "each person's own date of birth",
        ][$rules['age_basis']] ?? $rules['age_basis'];
        $text = $rules['min_age'] . ' or older on ' . $asOn->format('d M Y') . ', checked on the ' . $who;
        if ($rules['fund']) {
            $text .= '; ' . $rules['fund']->code . ' paid for ' . $asOn->format('M Y');
        }
        return $text . '; active and not expired. Member and spouse only.';
    }

    private static function fullName($title, $first, $middle, $last): string
    {
        return trim(preg_replace('/\s+/', ' ', implode(' ', [(string) $title, (string) $first, (string) $middle, (string) $last])));
    }

    /** Y-m-d, or null for empty / zero dates. */
    private static function dateOnly($value): ?string
    {
        if (empty($value) || strpos((string) $value, '0000-00-00') === 0) {
            return null;
        }
        $ts = strtotime((string) $value);
        return $ts ? date('Y-m-d', $ts) : null;
    }

    private static function comparePeople(array $a, array $b): int
    {
        return [$a['zone'] === '' ? 1 : 0, mb_strtolower($a['zone'])] <=> [$b['zone'] === '' ? 1 : 0, mb_strtolower($b['zone'])]
            ?: strnatcasecmp($a['memberno'], $b['memberno'])
            ?: $a['memberid'] <=> $b['memberid']
            ?: strcmp($a['person_type'], $b['person_type']); // 'm' before 's'
    }
}
