<section class="ac-flow">
    <div class="ac-showcase-intro">
        <div class="ac-editorial-intro">
            <h2>From Our Kitchen to Your Table</h2>
            <p>Fresh tropical fruits, locally grown vegetables, traditional Ugandan dishes and the unmistakable aroma of freshly baked challah — our table brings together the culinary worlds of Uganda and Judaism.</p>
            <p>Start your morning with locally grown coffee, avocado and seasonal fruits. Discover regional favourites such as matoke, groundnut sauce and freshly prepared vegetables.</p>
            <p>As Friday evening approaches, the pace changes. The Shabbat table is prepared, candles are lit, blessings are recited and families gather to welcome the seventh day.</p>
            <p>Our dining arrangements take Jewish dietary laws into consideration. Guests with particular Kashrut standards, food allergies or dietary preferences are encouraged to discuss their requirements with us before arrival.</p>
            <p><span lang="he" dir="rtl">בתיאבון</span> — Enjoy your meal.</p>
            <div class="ac-actions">
                <a class="ac-button ac-gold" href="#dining-menu">Explore the Menu</a>
                <a class="ac-button ac-light" href="{{ route('accommodation.enquiry.show',['kind'=>'dining','selection'=>'shabbat']) }}">Join Us for Shabbat</a>
                <a class="ac-button ac-light" href="{{ route('accommodation.enquiry.show',['kind'=>'dining','selection'=>'meal-plan']) }}">Customise Your Meal Plan</a>
            </div>
        </div>
        <x-accommodation.photo :photo="\App\Services\HospitalityPresentation::photo('menu-friday-evening')" />
    </div>
    <section class="ac-panel ac-tinted" id="dining-menu">
        <h2>Nasenyi Dining Menu</h2>
        <p>Breakfast and light bites, the Ugandan kitchen, international favourites, Shabbat meals, children’s plates, desserts and refreshments. Prices are in UGX per serving unless stated.</p>
        <a class="ac-button ac-gold" href="{{ asset('media/nasenyi-dining-menu.pdf') }}" download>Download the full menu (PDF)</a>
    </section>
    <div class="ac-grid ac-menu-grid">
        @foreach(\App\Services\HospitalityPresentation::menu() as $category => $dishes)
            <section class="ac-panel ac-image-card ac-menu-card">
                <x-accommodation.photo :photo="\App\Services\HospitalityPresentation::photo(\App\Services\HospitalityPresentation::menuPhotoSlot($category))" />
                <details class="ac-menu-group" @if($loop->first) open @endif>
                <summary>{{ $category }}</summary>
                @if($loop->first)<p>Morning service by arrangement.</p>@endif
                <dl class="ac-menu-items">
                    @foreach($dishes as $dish)
                        <div>
                            <dt>{{ $dish['name'] }} @if($dish['price'] !== null)<span>{{ number_format($dish['price']) }}</span>@endif</dt>
                            <dd>{{ $dish['description'] }} @if($dish['advance'])<small>Advance order</small>@endif
                                <x-accommodation.photo :photo="$dish" ratio="wide" />
                            </dd>
                        </div>
                    @endforeach
                </dl>
                </details>
            </section>
        @endforeach
    </div>
    <div class="ac-grid ac-menu-grid">
        <section class="ac-panel ac-image-card">
            <x-accommodation.photo :photo="\App\Services\HospitalityPresentation::photo('menu-friday-evening')" />
            <h3>Friday evening</h3>
            <p><strong>UGX 35,000 vegetarian / UGX 45,000 with fish per person.</strong></p>
            <p>Kiddush with kosher grape juice or wine when available, and challah. Fresh Israeli-style salad or hummus, seasonal vegetable soup, lemon tilapia or bean stew with rice and vegetables, followed by seasonal fruit or dairy-free honey cake.</p>
        </section>
        <section class="ac-panel ac-image-card">
            <x-accommodation.photo :photo="\App\Services\HospitalityPresentation::photo('menu-saturday-lunch')" />
            <h3>Saturday lunch</h3>
            <p><strong>UGX 25,000 per person. Advance reservation.</strong></p>
            <p>Kiddush and challah, seasonal salads and vegetables, vegetarian cholent with matooke or rice and seasonal vegetables, followed by a tropical fruit platter.</p>
        </section>
    </div>
    <h2>Meal plans</h2>
    <div class="ac-grid">
        @foreach(config('hospitality.meal_plans') as [$plan, $price, $description])
            <article class="ac-panel ac-editorial-card ac-image-card">
                <x-accommodation.photo :photo="\App\Services\HospitalityPresentation::photo('plan-'.\Illuminate\Support\Str::slug($plan))" />
                <h3>{{ $plan }}</h3><strong class="ac-price">{{ $price }}</strong><p>{{ $description }}</p>
            </article>
        @endforeach
    </div>
    <section class="ac-panel">
        <h2>Dietary information and reservations</h2>
        <p>Reserve Shabbat meals before arrival. Meal plans cover set menus. Fish, speciality dishes and extra drinks are quoted separately. Religious services are free. Pesach requires separate arrangements.</p>
        <p>Please advise us in advance of food allergies and specific Kashrut requirements. Dishes may contain or come into contact with wheat, eggs, milk, fish, groundnuts and sesame. Ask about ingredient verification, kitchen arrangements and religious supervision.</p>
    </section>
</section>
