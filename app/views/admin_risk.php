<?php include __DIR__ . '/partials/admin_nav.php'; ?>
<main id="main" class="page">
  <div class="wrap">
    <?= page_head('Risk', count($flags) . ' to review, ' . $reviewed . ' reviewed. A flag never blocks a payment; it asks a person to look.', null, '', 'Back office') ?>
    <?php if ($error): ?>
      <div class="note bad" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div>
    <?php endif; ?>
    <section class="card">
      <?php if (!$flags): ?>
        <?= empty_state('check', 'Nothing to review', 'Large first payments, payments at night and payments near the daily limit appear here.') ?>
      <?php else: ?>
        <div class="table">
          <table>
            <thead><tr><th scope="col">When</th><th scope="col">Payment</th><th scope="col">Why</th><th scope="col"><span class="sr-only">Decision</span></th></tr></thead>
            <tbody>
            <?php foreach ($flags as $f): ?>
              <tr data-flag="<?= e($f['rule']) ?>">
                <td class="small nowrap"><?= e(short_date($f['transaction_time'])) ?></td>
                <td class="small"><span class="mono"><?= e($f['trx_id']) ?></span><br><?= e(money($f['amount'])) ?>, <?= e($f['phone']) ?> to <?= e($f['transaction_to']) ?></td>
                <td class="small"><?= e($f['detail']) ?></td>
                <td class="nowrap">
                  <form method="post" class="row">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
                    <button class="btn btn-quiet btn-sm" name="action" value="clear" type="submit">Looks fine</button>
                    <button class="btn btn-sm" name="action" value="freeze" type="submit">Freeze account</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  </div>
</main>
<?php include __DIR__ . '/partials/foot.php'; ?>
