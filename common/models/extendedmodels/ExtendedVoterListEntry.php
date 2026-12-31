<?php

namespace common\models\extendedmodels;

use common\models\basemodels\VoterListEntry;

/**
 * One voter (member or spouse) in a voter list, with a snapshot of their details at export time.
 * A withdrawn entry keeps its serial number; the serial is never reused.
 */
class ExtendedVoterListEntry extends VoterListEntry
{
    const STATUS_INCLUDED = 'included';
    const STATUS_WITHDRAWN = 'withdrawn';

    /** Entry of this church, or null. */
    public static function findForInstitution(int $institutionId, int $id): ?self
    {
        return static::findOne(['id' => $id, 'institutionid' => $institutionId]);
    }

    /** @return string|null error message, null on success */
    public function withdraw(string $reason): ?string
    {
        $reason = trim($reason);
        if ($reason === '') {
            return 'Enter a reason for withdrawing this voter.';
        }
        $this->status = self::STATUS_WITHDRAWN;
        $this->withdrawn_reason = mb_substr($reason, 0, 255);
        return $this->save(false, ['status', 'withdrawn_reason']) ? null : 'Could not withdraw this voter.';
    }

    public function restore(): bool
    {
        $this->status = self::STATUS_INCLUDED;
        $this->withdrawn_reason = null;
        return (bool) $this->save(false, ['status', 'withdrawn_reason']);
    }

    public function getPersonLabel(): string
    {
        return $this->person_type === 's' ? 'Spouse' : 'Member';
    }
}
