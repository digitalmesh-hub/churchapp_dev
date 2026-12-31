<?php

use yii\helpers\Html;
use yii\helpers\Url;
use backend\assets\AppAsset;

/* @var $this yii\web\View */

$assetName = AppAsset::register($this);
$this->registerCssFile($assetName->baseUrl . '/theme/css/payment.css', ['depends' => [AppAsset::className()]]);
$this->registerJsFile($assetName->baseUrl . '/theme/js/Remember.payment.ui.js', ['depends' => [AppAsset::className()]]);
$this->title = 'Member Payments';
?>
<div class="col-md-12 col-sm-12 pageheader Mtop15">Member Payments</div>
<div class="col-md-12 col-sm-12 contentbg">
    <div class="pay-find" id="pay-find"
         data-search-url="<?= Html::encode(Url::to(['/payment/search-members'])) ?>"
         data-member-url="<?= Html::encode(Url::to(['/payment/member'])) ?>">
        <p class="pay-sub">Select a member to view and record payments</p>
        <div class="pay-card">
            <label for="pay-q">Member (search by name or membership number) <span class="pay-req">*</span></label>
            <div class="pay-sbox">
                <input type="text" id="pay-q" class="form-control" autocomplete="off" placeholder="Type at least 2 letters" aria-controls="pay-results">
                <span class="glyphicon glyphicon-search" aria-hidden="true"></span>
            </div>
            <ul class="pay-results" id="pay-results" role="listbox" style="display:none"></ul>
            <p class="pay-hint">Click a member to open their payments. You can also use the ↑ ↓ keys and press Enter.</p>
        </div>
    </div>
</div>
