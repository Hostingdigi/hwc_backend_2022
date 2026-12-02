/**
 * Shared filters for product listing pages (category, sub-categories, types, brand,
 * promotions, new arrivals, search):
 *   - #sortby / #showrecord dropdowns
 *   - brand checkboxes    (includes/brands.blade.php     -> setbrand(id),    id="brand{id}")
 *   - category checkboxes (includes/categories.blade.php -> setcategory(id), id="category{id}")
 *
 * Each change reads the current URL's query string, changes only that value and reloads the
 * same page. So every page keeps its own path and its other filters (searchkey, cid, bid, ...)
 * without page-specific URL code.
 */
(function ($) {
    function reloadWith(changes) {
        var params = new URLSearchParams(window.location.search);

        Object.keys(changes).forEach(function (key) {
            var value = changes[key];
            if (value === null || value === undefined || value === '') {
                params.delete(key);
            } else {
                params.set(key, value);
            }
        });

        params.delete('page'); // the result list changed, so start again from the first page

        var query = params.toString().replace(/%2C/gi, ','); // keep id lists readable: bid=1,2,3
        window.location = window.location.pathname + (query ? '?' + query : '');
    }

    // Add or remove one id in a comma-separated query value (bid / cid).
    function toggleId(param, id, checked) {
        var current = new URLSearchParams(window.location.search).get(param) || '';
        var ids = current.split(',').filter(function (v) {
            return v !== '' && v !== String(id);
        });
        if (checked) ids.push(String(id));

        var change = {};
        change[param] = ids.join(',');
        reloadWith(change);
    }

    window.setbrand = function (brandId) {
        toggleId('bid', brandId, $('#brand' + brandId).is(':checked'));
    };

    window.setcategory = function (categoryId) {
        toggleId('cid', categoryId, $('#category' + categoryId).is(':checked'));
    };

    $(document).on('change', '#sortby, #showrecord', function () {
        var sortby = $('#sortby').val();
        var show = $('#showrecord').val();
        if (sortby && show) reloadWith({ sortby: sortby, show: show });
    });
})(jQuery);
