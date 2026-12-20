@php($g = $customergroup)
@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
<div class="form-body">
    <div class="row">
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4">
                    <span>Group Name <span class="badge badge-dot badge-danger"> </span></span>
                </div>
                <div class="col-md-8">
                    <input type="text" id="GroupTitle" class="form-control @error('GroupTitle') is-invalid @enderror" name="GroupTitle" value="{{ old('GroupTitle', $g->GroupTitle) }}" placeholder="Group Name" maxlength="255" required>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4">
                    <span>Price Adjustment <span class="badge badge-dot badge-danger"> </span></span>
                </div>
                <div class="col-md-8">
                    <div class="form-group row mb-0">
                        <div class="col-md-4">
                            <input type="number" id="DiscountValue" class="form-control @error('DiscountValue') is-invalid @enderror" name="DiscountValue" value="{{ old('DiscountValue', $g->DiscountValue ?? 0) }}" min="0" step="1" placeholder="Value" required>
                        </div>
                        <div class="col-md-4">
                            <select name="type" class="form-control" id="type">
                                @foreach (\App\Models\CustomerGroup::TYPES as $value => $label)
                                    <option value="{{ $value }}" @selected((string) old('type', $g->type) === (string) $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <select name="DiscountType" class="form-control" id="DiscountType">
                                @foreach (\App\Models\CustomerGroup::UNITS as $value => $label)
                                    <option value="{{ $value }}" @selected((string) old('DiscountType', $g->DiscountType) === (string) $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <small class="text-muted">Whole numbers only. "Up" raises this group's prices, "Discount" lowers them. 0 means standard prices.</small>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4">
                    <span>Status</span>
                </div>
                <div class="col-md-8">
                    <select name="Status" class="form-control" id="Status">
                        @foreach (\App\Models\CustomerGroup::STATUSES as $value => $label)
                            <option value="{{ $value }}" @selected((string) old('Status', $g->Status) === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <small class="text-muted">An In-Active group's price adjustment is not applied (its product and brand group prices still are).</small>
                </div>
            </div>
        </div>
        <div class="col-md-8 offset-md-4">
            <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $submitLabel }}</button>
            <a href="{{ url('/admin/customergroup') }}" class="btn btn-outline-secondary mr-1 mb-1">Cancel</a>
        </div>
    </div>
</div>
