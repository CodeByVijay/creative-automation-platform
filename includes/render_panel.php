<div id="renderActionNotice" hidden></div>
<div class="d-flex flex-wrap gap-2 mb-3">
    <button type="button" class="btn btn-primary co-btn-primary" id="renderNowBtn">
        <i class="bi bi-play-circle me-1"></i>Render Now
    </button>
    <button type="button" class="btn btn-outline-primary" id="scheduleRenderBtn">
        <i class="bi bi-calendar-event me-1"></i>Schedule Render
    </button>
    <a class="btn btn-outline-secondary" href="<?= e(app_url('rendering/queue.php')) ?>">Render Queue</a>
</div>
<div class="p-3 rounded-3 border bg-light small" id="campaignRenderOutput" hidden aria-live="polite"></div>
