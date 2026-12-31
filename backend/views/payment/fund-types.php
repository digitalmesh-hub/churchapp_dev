<?php

use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\ActiveForm;
use backend\assets\AppAsset;
use backend\components\widgets\FlashResult;
use common\enums\PaymentFrequency;

/* @var $this yii\web\View */
/* @var $model common\models\extendedmodels\ExtendedFundType being added or edited */
/* @var $funds common\models\extendedmodels\ExtendedFundType[] all funds, active and inactive */

$assetName = AppAsset::register($this);
$this->registerCssFile($assetName->baseUrl . '/theme/css/payment.css', ['depends' => [AppAsset::className()]]);
$this->registerJsFile($assetName->baseUrl . '/theme/js/Remember.payment.ui.js', ['depends' => [AppAsset::className()]]);
$this->title = 'Fund Types';
$isNew = $model->isNewRecord;
?>
<div class="col-md-12 col-sm-12 pageheader Mtop15">Fund Types</div>
<div class="col-md-12 col-sm-12 contentbg">
    <div class="Mtop10"><?= FlashResult::widget(); ?></div>

    <div class="pay-card Mtop10">
        <h4><?= $isNew ? 'Add fund' : 'Edit fund ' . Html::encode($model->getOldAttribute('code')) ?></h4>
        <?php $form = ActiveForm::begin([
            'action' => $isNew ? ['/payment/fund-type-save'] : ['/payment/fund-type-save', 'id' => $model->id],
            'enableClientValidation' => false,
        ]); ?>
        <div class="pay-row">
            <div><?= $form->field($model, 'code')->textInput(['maxlength' => 20, 'placeholder' => 'e.g. MS']) ?></div>
            <div><?= $form->field($model, 'name')->textInput(['maxlength' => 100, 'placeholder' => 'e.g. Monthly subscription']) ?></div>
            <div><?= $form->field($model, 'default_frequency')->dropDownList(PaymentFrequency::options(), ['prompt' => '—']) ?></div>
            <div><?= $form->field($model, 'monthly_rate')->textInput(['inputmode' => 'decimal', 'placeholder' => 'Optional'])->hint('Pre-fills the amount: rate × months.') ?></div>
            <div><?= $form->field($model, 'sort_order')->textInput(['inputmode' => 'numeric']) ?></div>
        </div>
        <?= $form->field($model, 'required_for_voting')->checkbox()->hint('Voter lists check that this fund (MS) is paid for the as-on month.') ?>
        <div class="text-right">
            <?php if (!$isNew): ?>
                <a href="<?= Url::to(['/payment/fund-types']) ?>" class="btn btn-default">Cancel</a>
            <?php endif; ?>
            <?= Html::submitButton($isNew ? 'Add fund' : 'Save changes', ['class' => 'btn btn-primary']) ?>
        </div>
        <?php ActiveForm::end(); ?>
    </div>

    <div class="pay-card">
        <h4>Funds</h4>
        <div class="table-responsive">
            <table class="table table-bordered">
                <thead>
                    <tr><th>Code</th><th>Name</th><th>Default frequency</th><th class="text-right">Monthly rate</th><th>Voting</th><th>Status</th><th class="text-center">Actions</th></tr>
                </thead>
                <tbody>
                <?php foreach ($funds as $fund): ?>
                    <tr<?= $fund->active ? '' : ' class="text-muted"' ?>>
                        <td><span class="pay-tag"><?= Html::encode($fund->code) ?></span></td>
                        <td><?= Html::encode($fund->name) ?></td>
                        <td><?= Html::encode($fund->defaultFrequencyLabel) ?></td>
                        <td class="text-right"><?= $fund->monthly_rate !== null ? '₹' . Yii::$app->formatter->asDecimal($fund->monthly_rate, 2) : '' ?></td>
                        <td><?= $fund->required_for_voting ? 'Required' : '' ?></td>
                        <td><?= $fund->active ? 'Active' : 'Inactive' ?></td>
                        <td class="text-center">
                            <a href="<?= Url::to(['/payment/fund-types', 'id' => $fund->id]) ?>" class="btn btn-primary btn-sm">Edit</a>
                            <button type="button" class="btn btn-sm pay-fund-toggle <?= $fund->active ? 'btn-danger' : 'btn-success' ?>"
                                    data-id="<?= (int) $fund->id ?>" data-url="<?= Html::encode(Url::to(['/payment/fund-type-toggle'])) ?>">
                                <?= $fund->active ? 'Deactivate' : 'Activate' ?>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="pay-muted">An inactive fund keeps its payment history but can't be chosen for new payments.</p>
    </div>
</div>
