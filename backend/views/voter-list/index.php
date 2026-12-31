<?php

use yii\helpers\Html;
use yii\helpers\Url;
use kartik\date\DatePicker;
use backend\assets\AppAsset;
use backend\components\widgets\FlashResult;

/* @var $this yii\web\View */
/* @var $lists array[] id, as_on_date, title, batches, voters, last_export */
/* @var $votingFund common\models\extendedmodels\ExtendedFundType|null */

$assetName = AppAsset::register($this);
$this->registerCssFile($assetName->baseUrl . '/theme/css/payment.css', ['depends' => [AppAsset::className()]]);
$this->title = 'Voter Lists';
?>
<div class="col-md-12 col-sm-12 pageheader Mtop15">Voter Lists</div>
<div class="col-md-12 col-sm-12 contentbg">
    <div class="Mtop10"><?= FlashResult::widget(); ?></div>

    <form method="get" action="<?= Url::to(['/voter-list/view']) ?>" class="pay-card Mtop15" style="max-width:640px">
        <h4>Voters as on a date</h4>
        <label for="vl-date">As-on date <span class="pay-req">*</span></label>
        <div class="pay-row" style="align-items:flex-end">
            <div>
                <?= DatePicker::widget([
                    'name' => 'date', 'id' => 'vl-date', 'value' => date('d F Y'), 'readonly' => true, 'removeButton' => false,
                    'pluginOptions' => ['autoclose' => true, 'format' => 'dd MM yyyy', 'todayHighlight' => true],
                ]) ?>
            </div>
            <div style="flex:0 0 auto"><button type="submit" class="btn btn-primary">Continue</button></div>
        </div>
        <p class="pay-muted" style="margin:4px 0 0;font-size:13px">
            Any date, past or future. Each date has its own list: exporting again for the same date adds only new voters,
            and a different date starts a new list from serial 1.
        </p>
        <?php if (!$votingFund): ?>
            <div class="alert alert-warning Mtop10" style="margin-bottom:0">No fund is marked "required for voting". Set one under Payments → Fund Types before exporting.</div>
        <?php endif; ?>
    </form>

    <div class="pay-card">
        <h4>Earlier lists</h4>
        <?php if (!$lists): ?>
            <p class="pay-muted">No voter lists yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead><tr><th>As-on date</th><th>Title</th><th class="text-right">Batches</th><th class="text-right">Voters</th><th>Last export</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($lists as $l): ?>
                        <tr>
                            <td><?= Html::encode(date('d M Y', strtotime($l['as_on_date']))) ?></td>
                            <td><?= Html::encode((string) $l['title']) ?></td>
                            <td class="text-right"><?= (int) $l['batches'] ?></td>
                            <td class="text-right"><?= (int) $l['voters'] ?></td>
                            <td><?= $l['last_export'] ? Html::encode(date('d M Y, h:i A', strtotime($l['last_export']))) : '' ?></td>
                            <td><?= Html::a('Open', ['/voter-list/view', 'date' => $l['as_on_date']], ['class' => 'btn btn-default btn-sm']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
