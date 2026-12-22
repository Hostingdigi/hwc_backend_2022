{{-- Select all + bulk action confirm ($form: the list form's name), and the date pickers --}}
<script>
$(document).ready(function() {
	$('#select_all').change(function() {
		$('#{{ $form }} .row-check').prop('checked', this.checked);
	});
	$('#bulk_action').change(function() {
		if ($(this).val() == '') return;
		if ($('#{{ $form }} .row-check:checked').length == 0) {
			alert('Select records to continue !!');
			$(this).val('');
		} else if (confirm('Do you want to continue? (OK = Yes   Cancel = No)')) {
			document.{{ $form }}.submit();
		} else {
			$(this).val('');
		}
	});
});
</script>
<script src="{{asset('app-assets/vendors/js/pickers/pickadate/picker.js')}}"></script>
<script src="{{asset('app-assets/vendors/js/pickers/pickadate/picker.date.js')}}"></script>
<script>
$(function() {
	$('.pickadate').pickadate({ format: 'yyyy-mm-dd' });
});
</script>
