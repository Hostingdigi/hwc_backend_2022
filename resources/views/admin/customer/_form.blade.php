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
    $c = $customer;
    $row = function (string $label, bool $required = false) {
        return '<div class="col-md-4"><span>' . e($label) . ($required ? ' <span class="badge badge-dot badge-danger"> </span>' : '') . '</span></div>';
    };
@endphp
<div class="form-body">
    <div class="row">
        <div class="col-12"><h4 class="mb-1">Account</h4></div>
        <div class="col-12"><div class="form-group row">{!! $row('First Name', true) !!}
            <div class="col-md-8"><input type="text" name="cust_firstname" class="form-control @error('cust_firstname') is-invalid @enderror" value="{{ old('cust_firstname', $c->cust_firstname) }}" maxlength="50" required></div>
        </div></div>
        <div class="col-12"><div class="form-group row">{!! $row('Last Name', true) !!}
            <div class="col-md-8"><input type="text" name="cust_lastname" class="form-control @error('cust_lastname') is-invalid @enderror" value="{{ old('cust_lastname', $c->cust_lastname) }}" maxlength="50" required></div>
        </div></div>
        <div class="col-12"><div class="form-group row">{!! $row('Email (normal customer)') !!}
            <div class="col-md-8"><input type="email" name="cust_email" class="form-control @error('cust_email') is-invalid @enderror" value="{{ old('cust_email', $c->cust_email) }}" maxlength="100"></div>
        </div></div>
        <div class="col-12"><div class="form-group row">{!! $row('Username (corporate customer)') !!}
            <div class="col-md-8"><input type="text" name="cust_username" class="form-control @error('cust_username') is-invalid @enderror" value="{{ old('cust_username', $c->cust_username) }}" maxlength="100">
                <small class="text-muted">Enter an email, a username, or both. The customer logs in with either.</small></div>
        </div></div>
        <div class="col-12"><div class="form-group row">{!! $row($c->exists ? 'New Password' : 'Password', !$c->exists) !!}
            <div class="col-md-8"><input type="password" name="cust_password" class="form-control @error('cust_password') is-invalid @enderror" autocomplete="new-password" minlength="6" maxlength="50" @if (!$c->exists) required @endif>
                @if ($c->exists)<small class="text-muted">Leave blank to keep the current password.</small>@endif</div>
        </div></div>
        <div class="col-12"><div class="form-group row">{!! $row('Confirm Password', !$c->exists) !!}
            <div class="col-md-8"><input type="password" name="cust_password_confirmation" class="form-control" autocomplete="new-password" maxlength="50" @if (!$c->exists) required @endif></div>
        </div></div>
        <div class="col-12"><div class="form-group row">{!! $row('Group', true) !!}
            <div class="col-md-8"><select name="cust_type" class="form-control @error('cust_type') is-invalid @enderror">
                @foreach ($groups as $group)
                    <option value="{{ $group->Id }}" @selected((string) old('cust_type', $c->cust_type) === (string) $group->Id)>{{ $group->GroupTitle }}@if ((int) $group->Status !== \App\Models\CustomerGroup::ACTIVE) ({{ (int) $group->Status === \App\Models\CustomerGroup::DELETED ? 'deleted' : 'in-active' }})@endif</option>
                @endforeach
            </select></div>
        </div></div>
        <div class="col-12"><div class="form-group row">{!! $row('Access Level') !!}
            <div class="col-md-8"><label class="mb-0"><input type="checkbox" name="group_admin" value="1" @checked(old('group_admin', $c->group_admin) == 1)> Group Admin</label>
                <small class="d-block text-muted">A group admin also sees the quotations of the active customers in their group.</small></div>
        </div></div>

        <div class="col-12"><h4 class="mb-1 mt-1">Contact Particulars</h4></div>
        <div class="col-12"><div class="form-group row">{!! $row('Address Line 1', true) !!}
            <div class="col-md-8"><textarea name="cust_address1" class="form-control @error('cust_address1') is-invalid @enderror" maxlength="100" required>{{ old('cust_address1', $c->cust_address1) }}</textarea></div>
        </div></div>
        <div class="col-12"><div class="form-group row">{!! $row('Address Line 2') !!}
            <div class="col-md-8"><textarea name="cust_address2" class="form-control @error('cust_address2') is-invalid @enderror" maxlength="100">{{ old('cust_address2', $c->cust_address2) }}</textarea></div>
        </div></div>
        <div class="col-12"><div class="form-group row">{!! $row('City', true) !!}
            <div class="col-md-8"><input type="text" name="cust_city" class="form-control @error('cust_city') is-invalid @enderror" value="{{ old('cust_city', $c->cust_city) }}" maxlength="50" required></div>
        </div></div>
        <div class="col-12"><div class="form-group row">{!! $row('State') !!}
            <div class="col-md-8"><input type="text" name="cust_state" class="form-control @error('cust_state') is-invalid @enderror" value="{{ old('cust_state', $c->cust_state) }}" maxlength="50"></div>
        </div></div>
        <div class="col-12"><div class="form-group row">{!! $row('Country', true) !!}
            <div class="col-md-8"><select name="cust_country" class="form-control @error('cust_country') is-invalid @enderror" required>
                @foreach ($countries as $country)
                    <option value="{{ $country->countryid }}" @selected((string) old('cust_country', $c->cust_country) === (string) $country->countryid)>{{ $country->countryname }}</option>
                @endforeach
            </select></div>
        </div></div>
        <div class="col-12"><div class="form-group row">{!! $row('Zip Code', true) !!}
            <div class="col-md-8"><input type="text" name="cust_zip" class="form-control @error('cust_zip') is-invalid @enderror" value="{{ old('cust_zip', $c->cust_zip) }}" inputmode="numeric" maxlength="20" required>
                <small class="text-muted">Digits only, 3 to 10.</small></div>
        </div></div>
        <div class="col-12"><div class="form-group row">{!! $row('Mobile', true) !!}
            <div class="col-md-8"><input type="text" name="cust_phone" class="form-control @error('cust_phone') is-invalid @enderror" value="{{ old('cust_phone', $c->cust_phone) }}" inputmode="numeric" maxlength="20" required>
                <small class="text-muted">Digits only, 6 to 15. Spaces, dashes and + are removed when saved.</small></div>
        </div></div>
        <div class="col-12"><div class="form-group row">{!! $row('Landline') !!}
            <div class="col-md-8"><input type="text" name="cust_landline" class="form-control @error('cust_landline') is-invalid @enderror" value="{{ old('cust_landline', $c->cust_landline) }}" maxlength="20"></div>
        </div></div>
        <div class="col-12"><div class="form-group row">{!! $row('Office') !!}
            <div class="col-md-8"><input type="text" name="cust_office" class="form-control @error('cust_office') is-invalid @enderror" value="{{ old('cust_office', $c->cust_office) }}" maxlength="20"></div>
        </div></div>
        <div class="col-12"><div class="form-group row">{!! $row('Newsletter') !!}
            <div class="col-md-8"><label class="mb-0"><input type="checkbox" name="cust_newsletter" value="1" @checked(old('cust_newsletter', $c->cust_newsletter) == 1)> Receives newsletter and promotion events</label></div>
        </div></div>
        <div class="col-12"><div class="form-group row">{!! $row('Status') !!}
            <div class="col-md-8"><select name="cust_status" class="form-control">
                @foreach (\App\Models\Customer::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected((string) old('cust_status', $c->cust_status) === (string) $value)>{{ $label }}</option>
                @endforeach
            </select>
            <small class="text-muted">An In-Active customer cannot log in; setting it logs them out.</small></div>
        </div></div>
        <div class="col-md-8 offset-md-4">
            <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $submitLabel }}</button>
            <a href="{{ url('/admin/customer') }}" class="btn btn-outline-secondary mr-1 mb-1">Cancel</a>
        </div>
    </div>
</div>
