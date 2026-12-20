<script src="{{ asset('app-assets/vendors/js/pickers/pickadate/picker.js') }}"></script>
<script src="{{ asset('app-assets/vendors/js/pickers/pickadate/picker.date.js') }}"></script>
<script>
$(function () {
    'use strict';

    $('.pickadate').pickadate({ format: 'yyyy-mm-dd' });

    // Customers are searched on the server: there are too many to list in the page
    $('#customer_id').select2({
        placeholder: 'Any customer',
        allowClear: true,
        minimumInputLength: 2,
        ajax: {
            url: "{{ url('/admin/couponcode/customers') }}",
            dataType: 'json',
            delay: 300,
            data: function (params) { return { q: params.term }; },
            processResults: function (data) { return data; }
        }
    }).on('select2:clear', function () {
        // "Any customer" is stored as 0
        $(this).val('0').trigger('change');
    });

    // A percentage can't be over 100
    $('#discount_type').on('change', function () {
        $('#discount').attr('max', this.value === '1' ? 100 : null);
    }).trigger('change');
});
</script>
