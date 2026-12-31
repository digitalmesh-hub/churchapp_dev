<?php

namespace common\models\basemodels;

use Yii;

/**
 * This is the model class for table "voter_list" (one list per church per as-on date).
 *
 * @property int $id
 * @property int $institutionid
 * @property string $as_on_date
 * @property int $min_age
 * @property string $age_basis
 * @property int|null $fund_type_id
 * @property string|null $title
 * @property string $created_at
 * @property int|null $created_by
 *
 * @property VoterListBatch[] $batches
 * @property FundType $fundType
 */
class VoterList extends \yii\db\ActiveRecord
{
    public static function tableName()
    {
        return 'voter_list';
    }

    public function rules()
    {
        return [
            [['institutionid', 'as_on_date'], 'required'],
            [['institutionid', 'min_age', 'fund_type_id', 'created_by'], 'integer'],
            [['as_on_date', 'created_at'], 'safe'],
            [['age_basis'], 'in', 'range' => ['member', 'hof', 'each']],
            [['title'], 'string', 'max' => 150],
            [['institutionid', 'as_on_date'], 'unique', 'targetAttribute' => ['institutionid', 'as_on_date']],
        ];
    }

    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'institutionid' => 'Institution',
            'as_on_date' => 'As-on date',
            'min_age' => 'Minimum age',
            'age_basis' => 'Age checked on',
            'fund_type_id' => 'Fund required',
            'title' => 'Title',
            'created_at' => 'Created at',
            'created_by' => 'Created by',
        ];
    }

    public function getBatches()
    {
        return $this->hasMany(VoterListBatch::className(), ['voter_list_id' => 'id'])->orderBy(['batch_no' => SORT_ASC]);
    }

    public function getFundType()
    {
        return $this->hasOne(FundType::className(), ['id' => 'fund_type_id']);
    }
}
