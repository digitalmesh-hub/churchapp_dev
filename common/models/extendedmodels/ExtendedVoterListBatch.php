<?php

namespace common\models\extendedmodels;

use common\models\basemodels\VoterListBatch;

/**
 * One export run of a voter list. Batch 1 is the first export for the date; later batches hold
 * only people who were not in the list yet.
 */
class ExtendedVoterListBatch extends VoterListBatch
{
    /** @return int[] [first serial, last serial] of this batch, or [0, 0] when empty */
    public function serialRange(): array
    {
        $row = ExtendedVoterListEntry::find()
            ->select(['first' => 'MIN(serial_no)', 'last' => 'MAX(serial_no)'])
            ->where(['batch_id' => $this->id])
            ->asArray()
            ->one();
        return [(int) ($row['first'] ?? 0), (int) ($row['last'] ?? 0)];
    }
}
