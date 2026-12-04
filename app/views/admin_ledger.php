<?php include __DIR__ . '/partials/admin_nav.php'; ?>
<main id="main" class="page">
  <div class="wrap">
    <?= page_head('Ledger', 'Every movement is written twice, out of one account and into another, so the books must add up to zero.', null, '', 'Back office') ?>

    <?php if ($error): ?>
      <div class="note bad" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div>
    <?php endif; ?>

    <section class="card">
      <div class="card-h"><h2>Ledger check</h2></div>
      <p class="ledger-verdict <?= $books['balanced'] ? 'ok' : 'bad' ?>" data-ledger="<?= $books['balanced'] ? 'balanced' : 'unbalanced' ?>">
        <?= $books['balanced'] ? 'Balanced. The ledger adds up to zero and every wallet matches its entries.'
                               : 'Not balanced. Look at the rows below before anything else.' ?>
      </p>
      <div class="table">
        <table>
          <thead><tr><th scope="col">Account</th><th scope="col" class="num">Balance</th></tr></thead>
          <tbody>
          <?php foreach ($books['system'] as $row): ?>
            <tr><td class="mono small"><?= e($row['account']) ?></td><td class="num mono"><?= e(money((int) $row['paisa'] / 100)) ?></td></tr>
          <?php endforeach; ?>
            <tr><th scope="row">Whole ledger</th><td class="num mono"><?= e(money($books['total'] / 100)) ?></td></tr>
          </tbody>
        </table>
      </div>
      <?php if ($books['mismatched']): ?>
        <h3>Wallets that do not match</h3>
        <ul>
          <?php foreach ($books['mismatched'] as $w): ?>
            <li class="mono small"><?= e($w['phone']) ?>: balance <?= e(money($w['balance_paisa'] / 100)) ?>, ledger <?= e(money($w['ledger_paisa'] / 100)) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <section class="card">
      <div class="card-h"><h2>Reverse a transfer</h2></div>
      <p class="small muted">Only Send Money between wallets. The original stays in the history, marked reversed, and a new entry moves the money back.</p>
      <form method="post" class="stack">
        <?= csrf_field() ?>
        <label for="trx_id">Transaction id</label>
        <input id="trx_id" name="trx_id" class="mono" required maxlength="14" list="recent-trx">
        <datalist id="recent-trx">
          <?php foreach ($recent as $t): ?>
            <option value="<?= e($t['trx_id']) ?>"><?= e(money($t['amount'])) ?>, <?= e($t['transaction_from']) ?> to <?= e($t['transaction_to']) ?></option>
          <?php endforeach; ?>
        </datalist>
        <label for="reason">Reason</label>
        <input id="reason" name="reason" required minlength="5" maxlength="120">
        <button class="btn" type="submit">Reverse it</button>
      </form>
    </section>
  </div>
</main>
<?php include __DIR__ . '/partials/foot.php'; ?>
