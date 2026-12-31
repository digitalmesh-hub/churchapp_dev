<?php

namespace common\models\basemodels;

use Yii;

/**
 * This is the model class for table "member_payment_item" (one fund for one period on a receipt).
 *
 * @property int $id
 * @property int $payment_id
 * @property int $institutionid
 * @property int $memberid
 * @property int $fund_type_id
 * @property string $frequency
 * @property string $paid_for
 * @property string $period_from
 * @property string $period_to
 * @property string $amount
 *
 * @property MemberPayment $payment
 * @property FundType $fundType
 * @property Member $member
 */
class MemberPaymentItem extends \yii\db\ActiveRecord
{
    /**
     * @inheritdoc
     */
    public static function tableName()
    {
        return 'member_payment_item';
    }

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['payment_id', 'institutionid', 'memberid', 'fund_type_id', 'frequency', 'period_from', 'period_to', 'amount'], 'required'],
            [['payment_id', 'institutionid', 'memberid', 'fund_type_id'], 'integer'],
            [['period_from', 'period_to'], 'safe'],
            [['amount'], 'number'],
            [['frequency'], 'string', 'max' => 20],
            [['paid_for'], 'in', 'range' => ['family', 'member', 'spouse']],
            [['payment_id'], 'exist', 'skipOnError' => true, 'targetClass' => MemberPayment::className(), 'targetAttribute' => ['payment_id' => 'id']],
            [['fund_type_id'], 'exist', 'skipOnError' => true, 'targetClass' => FundType::className(), 'targetAttribute' => ['fund_type_id' => 'id']],
            [['memberid'], 'exist', 'skipOnError' => true, 'targetClass' => Member::className(), 'targetAttribute' => ['memberid' => 'memberid']],
        ];
    }

    /**
     * @inheritdoc
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'payment_id' => 'Payment',
            'institutionid' => 'Institution',
            'memberid' => 'Member',
            'fund_type_id' => 'Fund',
            'frequency' => 'Frequency',
            'paid_for' => 'Paid For',
            'period_from' => 'Period From',
            'period_to' => 'Period To',
            'amount' => 'Amount',
        ];
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getPayment()
    {
        return $this->hasOne(MemberPayment::className(), ['id' => 'payment_id']);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getFundType()
    {
        return $this->hasOne(FundType::className(), ['id' => 'fund_type_id']);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getMember()
    {
        return $this->hasOne(Member::className(), ['memberid' => 'memberid']);
    }
}
