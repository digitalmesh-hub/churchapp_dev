<?php

namespace common\models\basemodels;

use Yii;

/**
 * This is the model class for table "member_payment" (one receipt).
 *
 * @property int $id
 * @property int $institutionid
 * @property int $memberid
 * @property string|null $receipt_no
 * @property string $payment_date
 * @property string $payment_mode
 * @property string|null $reference_no
 * @property string $total_amount
 * @property string|null $remarks
 * @property string $created_at
 * @property int|null $created_by
 * @property string|null $updated_at
 * @property int|null $updated_by
 *
 * @property Institution $institution
 * @property Member $member
 * @property MemberPaymentItem[] $items
 */
class MemberPayment extends \yii\db\ActiveRecord
{
    /**
     * @inheritdoc
     */
    public static function tableName()
    {
        return 'member_payment';
    }

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['institutionid', 'memberid', 'payment_date', 'payment_mode', 'total_amount'], 'required'],
            [['institutionid', 'memberid', 'created_by', 'updated_by'], 'integer'],
            [['payment_date', 'created_at', 'updated_at'], 'safe'],
            [['total_amount'], 'number'],
            [['receipt_no'], 'string', 'max' => 50],
            [['payment_mode'], 'string', 'max' => 20],
            [['reference_no'], 'string', 'max' => 100],
            [['remarks'], 'string', 'max' => 255],
            [['institutionid', 'receipt_no'], 'unique', 'targetAttribute' => ['institutionid', 'receipt_no'], 'skipOnEmpty' => true],
            [['institutionid'], 'exist', 'skipOnError' => true, 'targetClass' => Institution::className(), 'targetAttribute' => ['institutionid' => 'id']],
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
            'institutionid' => 'Institution',
            'memberid' => 'Member',
            'receipt_no' => 'Receipt No',
            'payment_date' => 'Payment Date',
            'payment_mode' => 'Payment Mode',
            'reference_no' => 'Reference No',
            'total_amount' => 'Total Amount',
            'remarks' => 'Remarks',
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

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getMember()
    {
        return $this->hasOne(Member::className(), ['memberid' => 'memberid']);
    }

    /**
     * @return \yii\db\ActiveQuery
     */
    public function getItems()
    {
        return $this->hasMany(MemberPaymentItem::className(), ['payment_id' => 'id']);
    }
}
