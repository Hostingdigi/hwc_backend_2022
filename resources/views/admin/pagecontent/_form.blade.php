{{-- Page content form, shared by create and edit. Needs $pagecontent, $parents (top level pages: Id => title) and $submitLabel. --}}
@php
    $isSystem = $pagecontent->exists && $pagecontent->isSystem();
    $hasChildren = $hasChildren ?? false;
    $parentValue = (string) old('parent_id', (int) $pagecontent->parent_id);
@endphp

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
                <div class="col-md-4"><span>Page Title <span class="badge badge-dot badge-danger"> </span></span></div>
                <div class="col-md-8">
                    <input type="text" id="EnTitle" class="form-control @error('EnTitle') is-invalid @enderror" name="EnTitle" placeholder="Name" maxlength="255" value="{{ old('EnTitle', $pagecontent->EnTitle) }}" required>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>Menu notes</span></div>
                <div class="col-md-8">
                    <textarea name="ShortDesc" class="form-control @error('ShortDesc') is-invalid @enderror" id="ShortDesc">{{ old('ShortDesc', $pagecontent->EnContent) }}</textarea>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>Parent Type <span class="badge badge-dot badge-danger"> </span></span></div>
                <div class="col-md-8">
                    <select name="parent_id" class="form-control @error('parent_id') is-invalid @enderror" id="parent_id" required>
                        <option value="0" @selected($parentValue === '0')>Top Level</option>
                        @unless ($hasChildren)
                            @foreach ($parents as $parentId => $parentTitle)
                                <option value="{{ $parentId }}" @selected($parentValue === (string) $parentId)>{{ $parentTitle }}</option>
                            @endforeach
                        @endunless
                    </select>
                    @if ($hasChildren)<small class="text-muted">This page has sub pages, so it stays at the top level.</small>@endif
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>Page URL <span class="badge badge-dot badge-danger"> </span></span></div>
                <div class="col-md-8">
                    <div class="input-group">
                        <div class="input-group-prepend"><span class="input-group-text">{{ url('/') }}/</span></div>
                        <input type="text" id="UniqueKey" class="form-control @error('UniqueKey') is-invalid @enderror" name="UniqueKey" placeholder="page-url" maxlength="255" value="{{ old('UniqueKey', $pagecontent->UniqueKey) }}" @if ($isSystem) readonly @endif required>
                    </div>
                    @if ($isSystem)
                        <small class="text-muted">The site uses this page, so its URL cannot change.</small>
                    @else
                        <small class="text-muted">Letters, numbers, - and _ only.</small>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>Menu Type <span class="badge badge-dot badge-danger"> </span></span></div>
                <div class="col-md-8">
                    <select name="menu_type" class="form-control @error('menu_type') is-invalid @enderror" id="menu_type" required>
                        @foreach (\App\Models\PageContent::MENU_TYPES as $value => $label)
                            <option value="{{ $value }}" @selected((string) old('menu_type', (int) $pagecontent->menu_type) === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>Banner Type <span class="badge badge-dot badge-danger"> </span></span></div>
                <div class="col-md-8">
                    @foreach (\App\Models\PageContent::BANNER_TYPES as $value => $label)
                        <label class="mr-2"><input type="radio" name="banner_type" value="{{ $value }}" @checked((string) old('banner_type', (int) $pagecontent->banner_type) === (string) $value) required> {{ $label }}</label>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>Banner Image</span></div>
                <div class="col-md-8">
                    <div class="custom-file">
                        <input type="file" name="banner_image" id="banner_image" class="custom-file-input @error('banner_image') is-invalid @enderror" accept=".jpg,.jpeg,.png,.gif,.webp">
                        <label class="custom-file-label" for="banner_image">Choose file</label>
                    </div>
                    <div class="imageOutput mt-1"></div>
                    <small class="text-muted">JPG, PNG, GIF or WEBP, up to 5 MB.@if ($pagecontent->banner_image) Leave empty to keep the current image.@endif</small>
                    @if ($pagecontent->banner_image)
                        <div class="geeks mt-1"><img src="{{ url('/uploads/pagecontent/'.$pagecontent->banner_image) }}" alt=""></div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>Page Content</span></div>
                <div class="col-md-8">
                    <textarea id="editor" class="form-control" name="ChContent" placeholder="Type page content ...">{{ old('ChContent', $pagecontent->ChContent) }}</textarea>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>SEO Page Title</span></div>
                <div class="col-md-8">
                    <input type="text" id="meta_title" class="form-control @error('meta_title') is-invalid @enderror" name="meta_title" placeholder="Meta Title" value="{{ old('meta_title', $pagecontent->meta_title) }}">
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>SEO Meta Keywords</span></div>
                <div class="col-md-8">
                    <input type="text" id="meta_keywords" class="form-control @error('meta_keywords') is-invalid @enderror" name="meta_keywords" placeholder="Meta Keywords" value="{{ old('meta_keywords', $pagecontent->meta_keywords) }}">
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>SEO Meta Description</span></div>
                <div class="col-md-8">
                    <textarea id="meta_description" class="form-control @error('meta_description') is-invalid @enderror" name="meta_description" placeholder="Meta Description">{{ old('meta_description', $pagecontent->meta_description) }}</textarea>
                    <small class="text-muted">Empty SEO fields use the page title and the home page's description and keywords.</small>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>Status</span></div>
                <div class="col-md-8">
                    <select name="display_status" class="form-control" id="display_status" required>
                        @foreach (\App\Models\PageContent::STATUSES as $value => $label)
                            <option value="{{ $value }}" @selected((string) old('display_status', (int) $pagecontent->display_status) === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="form-group row">
                <div class="col-md-4"><span>Rights to edit <span class="badge badge-dot badge-danger"> </span></span></div>
                <div class="col-md-8">
                    <select name="rights_to_visible" class="form-control" id="rights_to_visible" required>
                        @foreach (\App\Models\PageContent::RIGHTS as $value => $label)
                            <option value="{{ $value }}" @selected((string) old('rights_to_visible', $pagecontent->rights_to_visible) === (string) $value)>{{ $label }}</option>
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
