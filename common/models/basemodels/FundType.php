<?php

namespace common\models\basemodels;

use Yii;

/**
 * This is the model class for table "fund_type".
 *
 * @property int $id
 * @property int $institutionid
 * @property string $code
 * @property string $name
 * @property string|null $default_frequency
 * @property string|null $monthly_rate
 * @property int $required_for_voting
 * @property int $sort_order
 * @property int $active
 * @property string $created_at
 * @property int|null $created_by
 * @property string|null $updated_at
 * @property int|null $updated_by
 *
 * @property Institution $institution
 */
class FundType extends \yii\db\ActiveRecord
{
    /**
     * @inheritdoc
     */
    public static function tableName()
    {
        return 'fund_type';
    }

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['institutionid', 'code', 'name'], 'required'],
            [['institutionid', 'required_for_voting', 'sort_order', 'active', 'created_by', 'updated_by'], 'integer'],
            [['monthly_rate'], 'number'],
            [['created_at', 'updated_at'], 'safe'],
            [['code', 'default_frequency'], 'string', 'max' => 20],
            [['name'], 'string', 'max' => 100],
            [['institutionid', 'code'], 'unique', 'targetAttribute' => ['institutionid', 'code']],
            [['institutionid'], 'exist', 'skipOnError' => true, 'targetClass' => Institution::className(), 'targetAttribute' => ['institutionid' => 'id']],
        ];
    }

    /**
     * @inheritdoc
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'institutionid' => 'Institution',
            'code' => 'Code',
            'name' => 'Name',
            'default_frequency' => 'Default Frequency',
            'monthly_rate' => 'Monthly Rate',
            'required_for_voting' => 'Required For Voting',
            'sort_order' => 'Sort Order',
            'active' => 'Active',
            'created_at' => 'Created At',
            'created_by' => 'Created By',
            'updated_at' => 'Updated At',
            'updated_by' => 'Updated By',
        ];
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getInstitution()
    {
        return $this->hasOne(Institution::className(), ['id' => 'institutionid']);
    }
}
