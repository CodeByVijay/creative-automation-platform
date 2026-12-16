<div class="modal fade" id="renderReviewModal" tabindex="-1" aria-labelledby="renderReviewTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable modal-dialog-centered">
        <form class="modal-content" id="renderReviewForm">
            <div class="modal-header">
                <h2 class="modal-title h5" id="renderReviewTitle">Approve Final Video and Render</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="renderModalError" hidden></div>
                <label class="form-label fw-semibold" for="renderMode">When should this video render?</label>
                <select class="form-select mb-3" name="mode" id="renderMode" data-select2="false">
                    <option value="now">Render Now</option>
                    <option value="overnight">Render Overnight</option>
                    <option value="custom">Choose Date and Time</option>
                </select>
                <div id="renderDateGroup" class="mb-3" hidden>
                    <label class="form-label fw-semibold" for="renderDate">Date and time (<?= e($defaults['timezone']) ?>)</label>
                    <input class="form-control" type="datetime-local" name="scheduled" id="renderDate">
                </div>
                <p class="small text-muted">Overnight window <?= e($defaults['render_start'] . '–' . $defaults['render_end'] . ' · ' . $defaults['timezone']) ?>. Your video will run when an eligible worker is available.</p>
                <label class="form-label fw-semibold" for="renderTiming">Narration and timeline</label>
                <select class="form-select" name="timing" id="renderTiming" data-select2="false">
                    <option value="exact">Use saved scene timing when it aligns with narration</option>
                    <option value="match">Match the timeline to measured narration</option>
                    <option value="pad">Keep the target duration and allow silence after narration</option>
                </select>
                <p class="form-text">Matching narration adjusts scene durations proportionally. Padding requires the scene timeline to match the target and adds silence after the voiceover.</p>
                <div id="renderVerifiedSummary" class="alert alert-info small mt-3" role="status" hidden></div>
                <label class="form-check co-render-confirm mt-2" id="renderApproveLabel" hidden>
                    <input class="form-check-input" type="checkbox" name="approved" value="1">
                    <span class="form-check-label">I approve these saved scenes, narration and branding for this video.</span>
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-primary co-btn-primary" id="renderSubmit">Check Saved Campaign</button>
            </div>
        </form>
    </div>
</div>
