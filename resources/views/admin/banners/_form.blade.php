{{-- Banner form (banner master and promotions), shared by add and edit. Needs $cfg, $banner and $submitLabel. --}}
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
                <div class="col-md-4"><span>Banner Title <span class="badge badge-dot badge-danger"> </span></span></div>
                <div class="col-md-8">
                    <input type="text" id="ban_name" class="form-control @error('ban_name') is-invalid @enderror" name="ban_name" placeholder="Banner Name" maxlength="255" value="{{ old('ban_name', $banner->ban_name) }}" required>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>{{ $cfg['ads'] ? 'Banner Link' : 'Masthead Images Link' }}</span></div>
                <div class="col-md-8">
                    <input type="text" id="ban_link" class="form-control @error('ban_link') is-invalid @enderror" name="ban_link" placeholder="https://www.hardwarecity.com.sg/new-arrival or /new-arrival" maxlength="255" value="{{ old('ban_link', $banner->ban_link) }}">
                    <small class="text-muted">Where the banner goes when clicked. Leave empty for no link.</small>
                </div>
            </div>
        </div>
@php
    $imageFields = $cfg['ads']
        ? [['EnBanimage', 'Banner Image', false]] // an ad needs an image or a video: checked on save
        : [['EnBanimage', 'Masthead Image (Size: ' . $cfg['sizes']['EnBanimage'] . ')', !$banner->EnBanimage]];
    if ($cfg['mobile_image']) {
        $imageFields[] = ['EnBanMobileimage', 'Masthead Image for Mobile (Size: ' . $cfg['sizes']['EnBanMobileimage'] . ')', false];
    }
@endphp
@foreach ($imageFields as [$field, $label, $required])
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>{{ $label }} @if ($required)<span class="badge badge-dot badge-danger"> </span>@endif</span></div>
                <div class="col-md-8">
                    <div class="custom-file">
                        <input type="file" name="{{ $field }}" id="{{ $field }}" class="custom-file-input imageUpload @error($field) is-invalid @enderror" accept=".jpg,.jpeg,.png,.gif,.webp" data-preview="#{{ $field }}_preview" @if ($required) required @endif>
                        <label class="custom-file-label" for="{{ $field }}">Choose file</label>
                    </div>
                    <small class="text-muted">JPG, PNG, GIF or WEBP, up to 5 MB.@if ($banner->$field) Leave empty to keep the current image.@endif</small>
                    <div id="{{ $field }}_preview" class="mt-1"></div>
                    @if ($banner->$field)
                        <div class="geeks mt-1"><img src="{{ $cfg['model']::imageUrl($banner->$field) }}" alt="{{ $banner->ban_name }}"></div>
                    @endif
                </div>
            </div>
        </div>
@endforeach
@if ($cfg['ads'])
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>Video</span></div>
                <div class="col-md-8">
                    <textarea name="Video" id="Video" rows="3" class="form-control @error('Video') is-invalid @enderror" placeholder='<iframe src="https://www.youtube.com/embed/..."></iframe>'>{{ old('Video', $banner->Video) }}</textarea>
                    <small class="text-muted">Instead of an image: the embed code from YouTube (Share &gt; Embed).</small>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>Ad Display Page <span class="badge badge-dot badge-danger"> </span></span></div>
                <div class="col-md-8">
                    <select name="PageId" class="form-control @error('PageId') is-invalid @enderror" required>
                        <option value="">Select Page</option>
                        @foreach ($pages as $pageKey => $pageTitle)
                            <option value="{{ $pageKey }}" @selected((string) old('PageId', $banner->PageId) === (string) $pageKey)>{{ $pageTitle }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>Display Order</span></div>
                <div class="col-md-8">
                    <input type="number" min="0" max="99999" id="display_order" class="form-control @error('display_order') is-invalid @enderror" name="display_order" value="{{ old('display_order', $banner->display_order) }}" placeholder="Empty: after the page's other ads">
                </div>
            </div>
        </div>
@endif
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>Caption</span></div>
                <div class="col-md-8">
                    <textarea id="editor" class="form-control" name="ban_caption" placeholder="Type the caption ...">{{ old('ban_caption', $banner->ban_caption) }}</textarea>
                    @unless ($cfg['ads'])<small class="text-muted">Sent to the mobile app with the banner.</small>@endunless
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>Status</span></div>
                <div class="col-md-8">
                    <select name="ban_status" class="form-control" required>
                        @foreach ($cfg['model']::STATUSES as $value => $label)
                            <option value="{{ $value }}" @selected((string) old('ban_status', (int) $banner->ban_status) === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
        <div class="col-md-8 offset-md-4">
            <button type="submit" class="btn btn-primary mr-1 mb-1">{{ $submitLabel }}</button>
            <button type="reset" class="btn btn-outline-warning mr-1 mb-1">Reset</button>
        </div>
    </div>
</div>
