<div data-visitor-analytics="{{ route('site.visitor-analytics', absolute: false) }}">
    <button type="button" class="analytics-preferences" data-analytics-preferences hidden>Privacy preferences</button>
    <dialog class="analytics-dialog" data-analytics-dialog aria-labelledby="analytics-consent-title">
        <h2 id="analytics-consent-title">Analytics preferences</h2>
        <p>Allow optional first-party analytics to help us understand how visitors use this site. We record page paths, a random browser identifier and broad device, referral, approximate country and city information when available. Declining disables optional session analytics. We also count unlinked public page requests by broad location and hour without saving visitor identifiers or IP addresses in those totals. Location is estimated locally. Do Not Track and Global Privacy Control signals are respected.</p>
        <div><button type="button" data-analytics-choice="denied">Decline</button>
        <button type="button" data-analytics-choice="granted">Allow analytics</button></div>
    </dialog>
</div>
<style>
.analytics-preferences{display:block;margin:0 auto;padding:.7rem 1rem;color:inherit;text-decoration:underline}
.analytics-preferences[hidden]{display:none}
.analytics-dialog{inset:auto 1rem 1rem auto;margin:0;width:min(24rem,calc(100% - 2rem));border:1px solid #cad6e6;border-radius:1rem;padding:1.1rem;color:#092247;background:#fff;box-shadow:0 10px 36px #071b4138}
.analytics-dialog h2{font-size:1.18rem;margin-bottom:.3rem}
.analytics-dialog p{font-size:.92rem}
.analytics-dialog div{display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.8rem}
.analytics-dialog button{border:1px solid #164481;border-radius:.6rem;padding:.55rem .9rem}
.analytics-dialog button:last-child{background:#103765;color:#fff}
</style>
