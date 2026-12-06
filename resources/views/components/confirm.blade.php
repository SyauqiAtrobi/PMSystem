<dialog id="confirm-dialog" class="modal confirm-dialog" data-size="sm" aria-labelledby="confirm-dialog-title" aria-describedby="confirm-dialog-message">
    <div class="confirm-card">
        <span class="confirm-icon" data-tone="danger" data-confirm-icon aria-hidden="true">
            <i class="fa-solid fa-triangle-exclamation"></i>
        </span>
        <h2 id="confirm-dialog-title" class="confirm-title" data-confirm-title>Konfirmasi</h2>
        <p id="confirm-dialog-message" class="confirm-message" data-confirm-message>Lanjutkan tindakan ini?</p>
        <div class="confirm-reason" data-confirm-reason-wrap hidden>
            <label for="confirm-reason" class="label">Alasan <span aria-hidden="true">*</span></label>
            <textarea id="confirm-reason" class="input" rows="3" placeholder="Tulis alasan singkat" data-confirm-reason></textarea>
        </div>
        <div class="confirm-actions">
            <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
            <button type="button" class="btn btn-danger" data-confirm-accept>
                <span data-label>Lanjutkan</span>
            </button>
        </div>
    </div>
</dialog>
