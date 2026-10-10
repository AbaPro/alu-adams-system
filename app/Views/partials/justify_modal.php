<?php /* Shared justification dialog, used by forms with data-justify="…". Included once by the app layout. */ ?>
<div class="modal fade" id="justifyModal" tabindex="-1" aria-labelledby="justifyTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="justifyForm">
      <div class="modal-header">
        <h2 class="modal-title h5" id="justifyTitle"><?= icon('message-2') ?> Justification required</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="mb-2" id="justifyQuestion">Why are you making this change?</p>
        <label class="form-label" for="justifyReason"><?= e(t('Reason')) ?></label>
        <textarea class="form-control" id="justifyReason" rows="4" required minlength="<?= (int) setting('justification.min_length', 15) ?>"
                  placeholder="This is saved in the audit log with your name."></textarea>
        <div class="form-text">At least <?= (int) setting('justification.min_length', 15) ?> characters.</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary"><?= icon('check') ?> Continue</button>
      </div>
    </form>
  </div>
</div>
