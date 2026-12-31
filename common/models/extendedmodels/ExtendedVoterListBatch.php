<?php

namespace common\models\extendedmodels;

use common\models\basemodels\VoterListBatch;

/**
 * One export run of a voter list. Batch 1 is the first export for the date; later batches hold
 * only people who were not in the list yet.
 */
class ExtendedVoterListBatch extends VoterListBatch
{
    /**
     * First and last serial of every batch of a list, in one query.
     *
     * @return array<int, int[]> batch id => [first serial, last serial]
     */
    public static function serialRanges(int $listId): array
    {
        $rows = ExtendedVoterListEntry::find()
            ->select(['batch_id', 'first' => 'MIN(serial_no)', 'last' => 'MAX(serial_no)'])
            ->where(['voter_list_id' => $listId])
            ->groupBy('batch_id')
            ->asArray()
            ->all();
        $ranges = [];
        foreach ($rows as $row) {
            $ranges[(int) $row['batch_id']] = [(int) $row['first'], (int) $row['last']];
        }
        return $ranges;
    }
}
