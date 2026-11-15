@if(session('success'))
<div class="alert alert-success mt-5 mb-0" role="alert">
    <strong>Great!</strong> {{session('success')}}
    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
    <span aria-hidden="true">&times;</span>
    </button>
</div>
@endif
@if(session('failure'))
<div class="alert alert-danger mt-5 mb-0" role="alert">
    <strong>Oops!</strong> {{session('failure')}}
    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
    <span aria-hidden="true">&times;</span>
    </button>
</div>
@endif