<?php

namespace common\models\basemodels;

use Yii;

/**
 * This is the model class for table "voter_list_entry" (one voter: a member or a spouse).
 *
 * @property int $id
 * @property int $voter_list_id
 * @property int $batch_id
 * @property int $institutionid
 * @property int $memberid
 * @property string $person_type m = member, s = spouse
 * @property int $serial_no
 * @property string $voter_name
 * @property string|null $memberno
 * @property string|null $zone_name
 * @property string|null $dob
 * @property int|null $age_on_date
 * @property string|null $address
 * @property string $status included / withdrawn
 * @property string|null $withdrawn_reason
 *
 * @property VoterList $voterList
 * @property VoterListBatch $batch
 */
class VoterListEntry extends \yii\db\ActiveRecord
{
    public static function tableName()
    {
        return 'voter_list_entry';
    }

    public function rules()
    {
        return [
            [['voter_list_id', 'batch_id', 'institutionid', 'memberid', 'person_type', 'serial_no', 'voter_name'], 'required'],
            [['voter_list_id', 'batch_id', 'institutionid', 'memberid', 'serial_no', 'age_on_date'], 'integer'],
            [['dob'], 'safe'],
            [['person_type'], 'in', 'range' => ['m', 's']],
            [['status'], 'in', 'range' => ['included', 'withdrawn']],
            [['voter_name'], 'string', 'max' => 200],
            [['memberno'], 'string', 'max' => 75],
            [['zone_name', 'withdrawn_reason'], 'string', 'max' => 255],
            [['address'], 'string', 'max' => 500],
        ];
    }

    public function getVoterList()
    {
        return $this->hasOne(VoterList::className(), ['id' => 'voter_list_id']);
    }

    public function getBatch()
    {
        return $this->hasOne(VoterListBatch::className(), ['id' => 'batch_id']);
    }
}
