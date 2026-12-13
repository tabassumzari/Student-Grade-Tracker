<?php /* Expects $old, $errors, $action, $submitLabel, $cancelHref */ ?>
<?php if ($errors): ?>
  <div class="alert" role="alert"><?php foreach ($errors as $err): ?><div><?= $err ?></div><?php endforeach; ?></div>
<?php endif; ?>
<div class="card form-card">
  <form method="POST" action="<?= e($action) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="form-grid">
      <div class="form-group">
        <label for="name">Full name <span class="req">*</span></label>
        <input type="text" id="name" name="name" value="<?= e($old['name']) ?>" placeholder="e.g. Rohit Patil" maxlength="100" required autofocus>
      </div>
      <div class="form-group">
        <label for="roll_no">Roll number <span class="req">*</span></label>
        <input type="text" id="roll_no" name="roll_no" value="<?= e($old['roll_no']) ?>" placeholder="e.g. 21CE045" maxlength="20" required>
      </div>
      <div class="form-group">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= e($old['email']) ?>" placeholder="student@example.com" maxlength="100">
        <span class="hint">Optional</span>
      </div>
      <div class="form-group">
        <label for="division">Division</label>
        <select id="division" name="division">
          <option value="">No division</option>
          <?php foreach (['A','B','C','D'] as $d): ?>
            <option value="<?= $d ?>" <?= $old['division'] === $d ? 'selected' : '' ?>>Division <?= $d ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="form-actions">
      <button type="submit" class="btn btn-primary"><?= e($submitLabel) ?></button>
      <a href="<?= e($cancelHref) ?>" class="btn">Cancel</a>
    </div>
  </form>
</div>
