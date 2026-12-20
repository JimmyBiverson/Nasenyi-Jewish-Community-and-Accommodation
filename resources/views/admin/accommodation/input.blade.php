<label @class(['ac-admin-field','full'=>$wide??false])>{{ $label }}
    @if(($type??'text')==='textarea')<textarea name="{{ $name }}" rows="{{ $rows??4 }}" @required($required??false)>{{ old($name,$value??'') }}</textarea>
    @else<input type="{{ $type??'text' }}" name="{{ $name }}" value="{{ old($name,$value??'') }}" @required($required??false) @if(isset($min)) min="{{ $min }}" @endif @if(isset($max)) max="{{ $max }}" @endif>@endif
    @isset($hint)<small>{{ $hint }}</small>@endisset
</label>
