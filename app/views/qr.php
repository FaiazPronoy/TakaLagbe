<?php
include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/nav.php';
?>
<main id="main" class="page">
  <div class="wrap">
    <?= page_head(__('QR code'), __('Show your code to get paid. Scan another code to pay.'), ['account.php', __('Home')], badge: ['qr', 3]) ?>

    <div class="grid cols-2">
      <section class="card center rise" style="--n:1" aria-labelledby="myQr">
        <?= avatar($user['firstname'], $user['lastname'], $user['avatar_color'], 'mx') ?>
        <h2 class="m0" id="myQr"><?= e($user['firstname'] . ' ' . $user['lastname']) ?></h2>
        <p class="mono muted"><?= e($phone) ?></p>

        <div class="qr qr-lg settle" role="img" aria-label="<?= e(__('QR code for {phone}', ['phone' => $phone])) ?>"><?= QrCode::svg($payload, 5) ?></div>

        <?php if (valid_amount($amount)): ?>
          <p class="big-amt" style="font-size:var(--step-2)"><?= e(__('Asking for {amount}', ['amount' => money($amount)])) ?></p>
        <?php endif; ?>
        <p class="small muted"><?= __('Anyone on TakaLagbe can scan this to pay you.') ?></p>

        <form method="get" class="no-print mt-4" style="text-align:left">
          <div class="field">
            <label for="amount"><?= __('Ask for a set amount') ?> <span class="muted"><?= __('(optional)') ?></span></label>
            <div class="money"><span aria-hidden="true">৳</span>
              <input id="amount" name="amount" type="number" step="0.01" inputmode="decimal"
                     min="<?= MIN_AMOUNT ?>" value="<?= e($amount) ?>"></div>
          </div>
          <div class="row">
            <button class="btn" type="submit"><?= __('Update code') ?></button>
            <button class="btn btn-quiet js-only" type="button" data-print><?= icon('print') ?><?= __('Print') ?></button>
          </div>
        </form>
      </section>

      <section class="card rise no-print" style="--n:2" id="scan" aria-labelledby="scanTitle">
        <div class="card-h"><h2 id="scanTitle"><?= icon('camera') ?><?= __('Scan to pay') ?></h2></div>
        <p class="note" id="scanUnsupported" hidden><?= icon('info') ?>
          <span><?= __('This browser cannot read QR codes from the camera. Type the number on the send money page instead.') ?></span></p>
        <video id="scanVideo" playsinline muted hidden style="width:100%;border-radius:var(--r2);background:var(--ink)"></video>
        <p id="scanResult" class="small" aria-live="polite"></p>
        <div class="row">
          <button class="btn js-only" id="scanStart" type="button"><?= icon('camera') ?><?= __('Start camera') ?></button>
          <a class="btn btn-quiet" href="send_money.php"><?= __('Type a number instead') ?></a>
        </div>
      </section>
    </div>
  </div>
</main>

<script type="application/json" id="scan-text"><?= json_encode([
      'start' => __('Start camera'), 'stop' => __('Stop camera'),
      'notOurs' => __('That is not a TakaLagbe code.'), 'found' => __('Found {who}. Opening…'),
      'denied' => __('The camera was not allowed.'),
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="assets/js/scan.js?v=<?= e(APP_VERSION) ?>" defer></script>
<?php include __DIR__ . '/partials/foot.php'; ?>
