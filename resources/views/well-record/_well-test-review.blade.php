@if($reviewReport->status === 'submitted')
<section class="assets" aria-labelledby="review-decision-title"><div class="asset-panel">
<div class="asset-panel-head"><h2 id="review-decision-title">Review decision</h2><span>Report #{{ $reviewReport->id }} · Submitted</span></div>
@can('review', $reviewReport)
<p>Check the selected readings, units, calibration and notes before deciding. Your decision is recorded in the report history.</p>
<div class="row g-3"><div class="col-md-5"><form method="POST" action="{{ route('tv_tests.approve', $reviewReport) }}" data-confirm="Approve this report? The decision and reviewer will be recorded.">@csrf<button class="abtn primary" type="submit">Approve report</button></form></div>
<div class="col-md-7"><form method="POST" action="{{ route('tv_tests.reject', $reviewReport) }}" data-confirm="Return this report for revision? The author will see your reason.">@csrf<label for="review-return-reason">Reason for revision</label><textarea class="form-control mb-2" id="review-return-reason" name="review_notes" maxlength="1000" required rows="2" placeholder="Explain what needs to be corrected"></textarea><button class="abtn" type="submit">Return for revision</button></form></div></div>
@else
<p class="mb-0">{{ (int) $reviewReport->user_id === (int) auth()->id() ? 'You prepared this report. An independent authorized reviewer must approve it.' : 'Awaiting an independent authorized reviewer. Your current access does not allow a review decision.' }}</p>
@endcan
</div></section>
@endif
