<?php
include __DIR__ . '/head.php';
?>
<div class="auth">
  <aside class="auth-art">
    <?= guilloche(32) ?>
    <a class="brand" href="login.php"><span class="mark">৳</span><?= e(APP_NAME) ?></a>
    <div class="rise">
      <h1><?php if (isset($artTitle)): ?><?= e($artTitle) ?><?php else: ?>টাকা লাগবে?<br>চিন্তা নাই।<?php endif; ?></h1>
      <p><?= e($artText ?? __('Send money to friends, pay your bills, split the kacchi, and save up for Eid. All from one wallet.')) ?></p>
      <ul>
        <li><?= icon('shield') ?><?= __('Your money never gets stuck halfway') ?></li>
        <li><?= icon('lock') ?><?= __('A separate PIN for anything that moves money') ?></li>
        <li><?= icon('receipt') ?><?= __('A receipt for every payment, even failed ones') ?></li>
      </ul>
    </div>
  </aside>

  <main class="auth-form" id="main">
    <div class="auth-lang"><?= lang_button('lang-btn') ?>
      <button class="tool theme-btn" id="themeBtn" type="button" aria-label="<?= e(__('Switch theme')) ?>" aria-pressed="false">
        <span class="i-moon"><?= icon('moon') ?></span><span class="i-sun"><?= icon('sun') ?></span>
      </button></div>
