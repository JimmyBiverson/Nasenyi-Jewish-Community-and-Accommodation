<ol class="ac-progress" aria-label="Booking progress">
    @foreach([1=>'Stay details',2=>'Guest information',3=>'Add-ons',4=>'Review & payment',5=>'Confirmation'] as $number=>$label)
        <li @class(['ac-step-done'=>$number<$step,'ac-step-current'=>$number===$step]) @if($number===$step) aria-current="step" @endif>
            <span aria-hidden="true">{{ $number<$step?'✓':$number }}</span><strong>{{ $label }}</strong></li>
    @endforeach
</ol>
