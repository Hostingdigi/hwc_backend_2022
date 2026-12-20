{{-- Shared by create.blade.php and edit.blade.php. Needs: $couponcode, $selectedCustomer, $categoryOptions, $brands, $discountTypes, $customerTypes --}}
@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@php
    $value = fn ($field, $default = '') => old($field, $couponcode->{$field} ?? $default);
    $validity = $value('validity');
    $validity = $validity ? substr((string) $validity, 0, 10) : '';
@endphp

<div class="form-body">
    <div class="row">
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><label for="coupon_code">Coupon Code <span class="badge badge-dot badge-danger"> </span></label></div>
                <div class="col-md-8">
                    <input type="text" id="coupon_code" name="coupon_code" class="form-control" maxlength="50" required value="{{ $value('coupon_code') }}">
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><label for="customer_id">Customer</label></div>
                <div class="col-md-8">
                    <select name="customer_id" id="customer_id" class="form-control" style="width:100%;">
                        <option value="0">Any customer</option>
                        @if ($selectedCustomer)
                            <option value="{{ $selectedCustomer->cust_id }}" selected>{{ \App\Http\Controllers\Admin\CouponcodeController::customerLabel($selectedCustomer) }}</option>
                        @endif
                    </select>
                    <small class="text-muted">Type at least 2 letters of the name or email to search. Leave as "Any customer" for a coupon anyone can use.</small>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><label for="category_id">Category</label></div>
                <div class="col-md-8">
                    <select name="category_id" id="category_id" class="form-control">
                        <option value="0">Any category</option>
                        @foreach ($categoryOptions as $id => $label)
                            <option value="{{ $id }}" @selected((int) $value('category_id', 0) === (int) $id)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><label for="brand_id">Brand</label></div>
                <div class="col-md-8">
                    <select name="brand_id" id="brand_id" class="form-control">
                        <option value="0">Any brand</option>
                        @foreach ($brands as $brand)
                            <option value="{{ $brand->BrandId }}" @selected((int) $value('brand_id', 0) === (int) $brand->BrandId)>{{ $brand->EnName }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><label for="validity">Valid Until <span class="badge badge-dot badge-danger"> </span></label></div>
                <div class="col-md-8">
                    <input type="text" id="validity" class="form-control pickadate" name="validity" placeholder="YYYY-MM-DD" required value="{{ $validity }}">
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><label for="nooftimes">No of Times <span class="badge badge-dot badge-danger"> </span></label></div>
                <div class="col-md-8">
                    <input type="number" id="nooftimes" class="form-control" name="nooftimes" min="1" step="1" placeholder="No of Times" required value="{{ $value('nooftimes') }}">
                    <small class="text-muted">How many times it can be used: per customer for Individual and Group Admin, in total for Overall.</small>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><label for="discount_type">Discount</label></div>
                <div class="col-md-4">
                    <select name="discount_type" id="discount_type" class="form-control">
                        @foreach ($discountTypes as $id => $label)
                            <option value="{{ $id }}" @selected((int) $value('discount_type', 1) === $id)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <input type="number" id="discount" class="form-control" name="discount" min="0.01" step="0.01" placeholder="Discount Value" required value="{{ $value('discount') }}">
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><label for="customer_type">Customer Type</label></div>
                <div class="col-md-8">
                    <select name="customer_type" id="customer_type" class="form-control">
                        @foreach ($customerTypes as $id => $label)
                            <option value="{{ $id }}" @selected((int) $value('customer_type', 1) === $id)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><label for="status">Status</label></div>
                <div class="col-md-8">
                    <select name="status" id="status" class="form-control">
                        @foreach (\App\Models\Couponcode::STATUSES as $id => $label)
                            <option value="{{ $id }}" @selected((string) $value('status', 1) === (string) $id)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <small class="text-muted">An active coupon is set to Expired automatically after its Valid Until date. To use an expired coupon again, set a new date and choose Active.</small>
                </div>
            </div>
        </div>

        <div class="col-md-8 offset-md-4">
            <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $couponcode->exists ? 'Save' : 'Add' }}</button>
            <a href="{{ url('/admin/couponcode') }}" class="btn btn-outline-warning mr-1 mb-1">Cancel</a>
        </div>
    </div>
</div>
