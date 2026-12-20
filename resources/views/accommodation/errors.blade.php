@if(session('status'))<p class="ac-feedback" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="ac-feedback ac-error" role="alert"><strong>Check the details below</strong><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
