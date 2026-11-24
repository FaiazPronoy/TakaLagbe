<?php
$pageTitle = __('Reset password');
$artTitle  = __('Forgot it? Happens to everyone.');
$artText   = __('Your number, NID and date of birth, then a code sent to your phone. Your PIN stays as it was.');
include __DIR__ . '/partials/auth_top.php';
?>
    <div class="auth-box rise" style="--n:1">
      <a class="back" href="login.php"><?= icon('back') ?><?= __('Back to sign in') ?></a>
      <h2><?= __('Reset your password') ?></h2>

      <?php if ($done): ?>
        <div class="note ok" role="status"><?= icon('check') ?>
          <span><?= __('Done. Your password has been changed, and a note has gone to your notifications.') ?></span></div>
        <a class="btn btn-block" href="login.php"><?= __('Sign in') ?></a>
      <?php else: ?>
        <?= error_note($error) ?>
        <?php if ($step === 'code'): ?>
          <p class="muted"><?= __('We sent a 6 digit code to your number. It works for 10 minutes.') ?></p>
          <?php if ($demoText): ?>
            <p class="note warn small" data-demo-sms><?= icon('info') ?><span><?= __('Demo wallet, no SMS is sent. The text would say:') ?> <?= e($demoText) ?></span></p>
          <?php endif; ?>
          <form method="post">
            <?= csrf_field() ?>
            <div class="field">
              <label for="Code"><?= __('Code') ?></label>
              <input id="Code" name="Code" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" required autocomplete="one-time-code">
            </div>
            <div class="field">
              <label for="NewPassword"><?= __('New password') ?></label>
              <input id="NewPassword" name="NewPassword" type="password" required minlength="8" autocomplete="new-password">
            </div>
            <div class="field">
              <label for="ConfirmPassword"><?= __('Type it again') ?></label>
              <input id="ConfirmPassword" name="ConfirmPassword" type="password" required minlength="8" autocomplete="new-password">
            </div>
            <button class="btn btn-block" type="submit"><?= icon('lock') ?><?= __('Set new password') ?></button>
          </form>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="step" value="restart">
            <button class="btn-link small" type="submit"><?= __('Start again') ?></button>
          </form>
        <?php else: ?>
        <p class="muted"><?= __('Enter the details you opened the account with.') ?></p>
        <form method="post" data-once>
          <?= csrf_field() ?>
          <div class="field">
            <label for="Phone"><?= __('Mobile number') ?></label>
            <input id="Phone" name="Phone" type="tel" inputmode="numeric" maxlength="11" autocomplete="username"
                   pattern="01[3-9][0-9]{8}" required value="<?= e($phone) ?>">
          </div>
          <div class="grid cols-2">
            <div class="field">
              <label for="Nid"><?= __('National ID number') ?></label>
              <input id="Nid" name="Nid" inputmode="numeric" required maxlength="18">
            </div>
            <div class="field">
              <label for="Dob"><?= __('Date of birth') ?></label>
              <input id="Dob" name="Dob" type="date" required>
            </div>
          </div>
          <button class="btn btn-block" type="submit"><?= icon('send') ?><?= __('Send me a code') ?></button>
        </form>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </main>
</div>
</body>
</html>
