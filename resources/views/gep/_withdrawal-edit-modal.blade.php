<div class="modal modal-blur fade" id="gep-withdrawal-edit-modal" tabindex="-1" aria-labelledby="withdrawal-edit-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<header class="modal-header"><h2 class="modal-title" id="withdrawal-edit-title">Edit Withdrawal Details</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></header>
<form data-withdrawal-edit-form>@csrf<div class="modal-body"><p data-withdrawal-edit-student class="fw-semibold"></p><input type="hidden" name="version">
@include('gep._attendance-date',['dateId'=>'withdrawal-edit-date','dateName'=>'withdrawn_on','dateLabel'=>'Withdrawn Date','dateValue'=>''])
<div class="scholarship-field mt-3"><label for="withdrawal-edit-reason">Withdrawal Reason</label><input class="form-control" id="withdrawal-edit-reason" name="reason" maxlength="500" required></div>
<div class="scholarship-field mt-3"><label for="withdrawal-edit-notes">Additional Notes</label><textarea class="form-control" id="withdrawal-edit-notes" name="notes" maxlength="2000"></textarea></div>
<div class="alert alert-danger mt-3" data-withdrawal-edit-error role="alert" hidden></div></div>
<footer class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save Changes</button></footer></form>
</div></div></div>
