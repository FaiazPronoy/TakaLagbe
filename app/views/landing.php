<?php
$pageTitle = APP_NAME;
$frontDoor = true;
include __DIR__ . '/partials/head.php';
?>
<div class="land">
 <div class="land-top">
  <header class="land-bar">
    <a class="brand" href="index.php"><span class="mark">৳</span><?= e(APP_NAME) ?></a>
    <div class="land-tools">
      <?= lang_button('lang-btn') ?>
      <button class="tool theme-btn" id="themeBtn" type="button" aria-label="<?= e(__('Switch theme')) ?>" aria-pressed="false">
        <span class="i-moon"><?= icon('moon') ?></span><span class="i-sun"><?= icon('sun') ?></span>
      </button>
      <a class="btn btn-quiet" href="login.php"><?= __('Sign in') ?></a>
    </div>
  </header>

  <main id="main">
    <section class="land-hero">
      <div class="land-wrap land-hero-in">
        <div>
          <h1 lang="bn">টাকা লাগবে?<br>চিন্তা নাই।</h1>
          <p class="land-lead"><?= __('Send money, pay bills, split costs with friends and save toward a goal.') ?></p>
          <div class="land-cta">
            <a class="btn btn-brass" href="login.php?demo=1"><?= icon('user') ?><?= __('Try the demo wallet') ?></a>
            <a class="btn btn-ghost-light" href="signup.php"><?= __('Open a wallet') ?></a>
          </div>
        </div>

        <div class="land-balance" aria-label="<?= e(__('A sample wallet')) ?>">
          <?= guilloche(32) ?>
          <p class="small"><?= __('Demo balance') ?></p>
          <p class="land-amount">৳ 17,430<span>.16</span></p>
          <ul class="land-quick">
            <li><?= icon('send') ?><?= __('Send') ?></li>
            <li><?= icon('cash-out') ?><?= __('Cash out') ?></li>
            <li><?= icon('phone') ?><?= __('Recharge') ?></li>
            <li><?= icon('bolt') ?><?= __('Pay bill') ?></li>
          </ul>
        </div>
      </div>
    </section>
 </div>

    <section class="land-wrap land-block">
      <h2><?= __('What you can do') ?></h2>
      <div class="land-cards">
        <article class="land-card">
          <h3><?= icon('split') ?><?= __('Split a bill') ?></h3>
          <p class="small muted"><?= __('Kacchi for four') ?></p>
          <p class="land-big">৳ 1,200</p>
          <ul class="split-list">
            <li><span><?= __('You') ?></span><b>৳ 300</b><em class="st st-ok"><?= __('Paid') ?></em></li>
            <li><span>Rafi</span><b>৳ 300</b><em class="st st-ok"><?= __('Paid') ?></em></li>
            <li><span>Mim</span><b>৳ 300</b><em class="st st-wait"><?= __('Pending') ?></em></li>
            <li><span>Arko</span><b>৳ 300</b><em class="st st-wait"><?= __('Pending') ?></em></li>
          </ul>
        </article>

        <article class="land-card">
          <h3><?= icon('target') ?><?= __('Save for a goal') ?></h3>
          <p class="small muted"><?= __('Eid shopping') ?></p>
          <p class="land-big">৳ 6,500 <span class="muted small"><?= __('of') ?> ৳ 10,000</span></p>
          <div class="goal" role="img" aria-label="<?= e(__('65 percent saved')) ?>"><span style="width:65%"></span></div>
          <p class="small muted"><?= __('65% saved, 18 days to go') ?></p>
        </article>

        <article class="land-card land-receipt">
          <h3><?= icon('receipt') ?><?= __('Get a receipt') ?></h3>
          <dl>
            <div><dt><?= __('Sent to') ?></dt><dd>Rafi, 01800000002</dd></div>
            <div><dt><?= __('Amount') ?></dt><dd>৳ 500.00</dd></div>
            <div><dt><?= __('Fee') ?></dt><dd>৳ 0.00</dd></div>
            <div><dt><?= __('Status') ?></dt><dd><em class="st st-ok"><?= __('Successful') ?></em></dd></div>
          </dl>
          <p class="small muted">TKL7F3A91C2</p>
        </article>
      </div>
    </section>

    <section class="land-wrap land-block land-safe">
      <h2><?= __('How your money stays safe') ?></h2>
      <ul>
        <li><?= icon('lock') ?><div><b><?= __('A separate PIN for anything that moves money') ?></b>
          <span class="muted"><?= __('Your password opens the app. Sending, paying and cashing out also ask for your PIN.') ?></span></div></li>
        <li><?= icon('shield') ?><div><b><?= __('Your money never gets stuck halfway') ?></b>
          <span class="muted"><?= __('A transfer either finishes for both people or does not happen at all.') ?></span></div></li>
        <li><?= icon('alert') ?><div><b><?= __('Too many wrong tries locks the door') ?></b>
          <span class="muted"><?= __('After a few wrong passwords or PINs, the account waits before it lets anyone try again.') ?></span></div></li>
        <li><?= icon('receipt') ?><div><b><?= __('A receipt for every payment, even failed ones') ?></b>
          <span class="muted"><?= __('Every transaction has a reference you can look up later.') ?></span></div></li>
      </ul>
    </section>

    <section class="land-wrap land-block land-end">
      <p><?= __('TakaLagbe is a student project. It is a demo wallet and no real money moves.') ?></p>
      <a class="btn" href="login.php?demo=1"><?= __('Try the demo wallet') ?></a>
    </section>
  </main>

  <footer class="land-wrap land-foot small muted">
    <?= __('Made by Faiaz Abrar Zaman Pronoy, Sinthia Khandoker and Md. Jahirul Islam Zishan. All rights reserved.') ?>
  </footer>
</div>
<script src="assets/js/app.js?v=<?= e(APP_VERSION) ?>"></script>
</body>
</html>
