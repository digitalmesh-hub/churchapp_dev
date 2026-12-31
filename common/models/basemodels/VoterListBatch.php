<?php

namespace common\models\basemodels;

use Yii;

/**
 * This is the model class for table "voter_list_batch" (one export run of a voter list).
 *
 * @property int $id
 * @property int $voter_list_id
 * @property int $institutionid
 * @property int $batch_no
 * @property int $voter_count
 * @property string $generated_at
 * @property int|null $generated_by
 *
 * @property VoterList $voterList
 */
class VoterListBatch extends \yii\db\ActiveRecord
{
    public static function tableName()
    {
        return 'voter_list_batch';
    }

    public function rules()
    {
        return [
            [['voter_list_id', 'institutionid', 'batch_no'], 'required'],
            [['voter_list_id', 'institutionid', 'batch_no', 'voter_count', 'generated_by'], 'integer'],
            [['generated_at'], 'safe'],
        ];
    }

    public function getVoterList()
    {
        return $this->hasOne(VoterList::className(), ['id' => 'voter_list_id']);
    }
}
