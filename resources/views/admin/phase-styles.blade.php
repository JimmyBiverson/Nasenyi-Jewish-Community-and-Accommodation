<style>
:root{--paper:#f1f5fb;--ink:#0c2040;--brand:#16499c;--line:#dde6f3;--gold:#d9ac4c}
.shell{grid-template-columns:14.5rem minmax(0,1fr);transition:grid-template-columns .25s ease}
.sidebar{background:linear-gradient(180deg,#051731 3%,#0b2d61 72%,#091d3d);padding:1.55rem .8rem;position:sticky;top:0;height:100dvh;overflow:auto}
.sidebar .brand{padding-bottom:1.6rem;font-family:Georgia,serif;font-size:1.25rem;color:white}
.sidebar .brand small{font-family:system-ui,sans-serif;color:#bfcee4}
.sidebar nav{gap:.18rem}
.sidebar nav a,.sidebar summary{font-size:.88rem;padding:.6rem .72rem;border-radius:.55rem;font-weight:640;cursor:pointer}
.sidebar nav a:hover,.sidebar nav a[aria-current=page]{background:linear-gradient(105deg,#e0b954,#a77b2f);color:#10213c}
.sidebar details a{display:block;margin-left:.7rem}
.sidebar details[open]>summary{color:#ffdc87}
.topbar{justify-content:flex-start;padding:.7rem clamp(.85rem,2vw,1.6rem);gap:.75rem;position:relative;z-index:2}
.topbar a{margin-inline-end:0}.top-search{display:flex;gap:.35rem;flex:1;max-width:29rem}.top-search input{border-radius:2rem;background:#f4f7fd}
.topbar-right{display:flex;align-items:center;gap:.65rem;margin-left:auto}.topbar details{position:relative}.topbar summary{cursor:pointer;font-weight:700;white-space:nowrap}.profile-menu{position:absolute;right:0;top:2.3rem;width:12rem;background:white;padding:.8rem;border:1px solid var(--line);border-radius:.65rem;box-shadow:0 8px 25px #10213c20;display:grid;gap:.6rem}
.shell[data-sidebar-closed]{grid-template-columns:0 minmax(0,1fr)}.shell[data-sidebar-closed]>.sidebar{visibility:hidden;padding-inline:0}
.wrap{max-width:96rem;padding:clamp(.85rem,2vw,1.65rem)}
.dashboard-banner{border-radius:1rem;min-height:10rem;padding:clamp(1.2rem,3vw,2.25rem);display:flex;align-items:center;color:white;margin-bottom:1rem;background:linear-gradient(95deg,#051b3b 0%,#0b3b77e8 43%,#14395420 100%),url('/media/community/hero-dji0916.webp') center 47%/cover;border-bottom:3px solid #e0b958}
.dashboard-banner h1{font:700 clamp(1.9rem,4vw,3.3rem)/1.1 Georgia,serif;margin:.25rem 0 .45rem;letter-spacing:-.025em}.dashboard-banner p{margin:0;color:#f0f5ff}.dashboard-brandline{color:#ffdc87;letter-spacing:.18em;font-size:.7rem;font-weight:760;text-transform:uppercase}
.dashboard-metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,9.7rem),1fr));gap:.65rem;margin:0 0 .9rem}
.dashboard-metric[href]{color:inherit;text-decoration:none}
.dashboard-metric[href]:is(:hover,:focus-visible){border-color:#3264ae;background:#f4f8ff}
.dashboard-metric,.panel{border-radius:.85rem;box-shadow:0 3px 10px #1230680b;background:#fff;border:1px solid var(--line)}
.dashboard-metric{display:flex;gap:.65rem;padding:.9rem;align-items:flex-start;font-size:.78rem}.dashboard-metric strong,.dashboard-links strong{display:block;font-size:1.52rem;font-weight:820;line-height:1.2}.dashboard-metric small{display:block;color:#526786;margin-top:.2rem}.metric-icon{display:grid;place-items:center;font-size:1.22rem;width:2.2rem;height:2.2rem;flex:none;color:#1046a0;background:#e6efff;border-radius:.6rem}.dashboard-metric:nth-child(3n+2) .metric-icon{background:#fff2d7;color:#975813}.dashboard-metric:nth-child(3n) .metric-icon{background:#e4f5e9;color:#17743b}
.dashboard-grid,.analytics-charts,.analytics-breakdowns{display:grid;gap:.75rem;margin-bottom:.78rem}
.dashboard-grid{grid-template-columns:repeat(12,minmax(0,1fr));align-items:stretch}.dashboard-grid>.panel{grid-column:span 4}.dashboard-grid>.dash-traffic,.dashboard-grid>.dash-events{grid-column:span 5}.dashboard-grid>.dash-actions,.dashboard-grid>.dash-activity,.dashboard-grid>.dash-donations,.dashboard-grid>.dash-alerts{grid-column:span 3}.dashboard-grid>.dash-recent{grid-column:span 6}.dash-recent td{padding:.5rem .55rem}.dash-recent td:last-child{white-space:nowrap}.analytics-charts{grid-template-columns:1fr 1fr}.analytics-breakdowns{grid-template-columns:repeat(4,minmax(0,1fr))}
.dashboard-grid .panel,.analytics-charts .panel,.analytics-breakdowns .panel{min-width:0;padding:1rem}.dash-recent{grid-column:span 1}.dash-media{grid-column:span 1}
.panel-title{display:flex;align-items:baseline;justify-content:space-between;gap:.75rem;margin-bottom:.5rem;flex-wrap:wrap}.panel-title h2{margin:0}.panel-title a{font-size:.81rem}
.dashboard-links,.dashboard-media{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.55rem}.dashboard-links a{background:#f1f6fd;text-decoration:none;border:1px solid #dae6f7;border-radius:.6rem;padding:.8rem}.dashboard-links a:hover{background:#e3efff}
.dashboard-media img{width:100%;aspect-ratio:1.5;object-fit:cover;border-radius:.5rem}
.dashboard-chart canvas{height:12rem!important;width:100%!important}.chart-data{font-size:.78rem;margin:.3rem 0 .5rem}.chart-data .table-scroll{max-height:13rem}
.analytics-toolbar,.analytics-dates,.analytics-search{display:flex;align-items:end;gap:.55rem;flex-wrap:wrap}.analytics-toolbar{margin-bottom:.65rem}.analytics-dates label{font-size:.79rem;font-weight:700}.analytics-dates input,.analytics-dates select{display:block}.analytics-search{flex-wrap:nowrap}
.live-chip{display:inline-flex;align-items:center;gap:.35rem;background:#e5f5eb;color:#116332;border-radius:2rem;padding:.45rem .75rem;font-size:.86rem}.live-chip>span{height:.55rem;width:.55rem;border-radius:50%;background:#16843c}.analytics-period{color:#506384;font-size:.8rem}.rank-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:.12rem .5rem;align-items:center;font-size:.83rem;margin:.45rem 0;overflow-wrap:anywhere}.rank-row progress{grid-column:1/-1;width:100%;height:.52rem;accent-color:#2455c4}
.notification-row{padding:.8rem 0;border-bottom:1px solid var(--line)}.notification-row p{margin:.18rem 0}.notification-row time{display:block;color:var(--subtle);font-size:.78rem}
.analytics-settings{margin-top:.75rem}.analytics-settings summary{cursor:pointer;font-weight:bold}.analytics-settings form{margin-top:1rem}.link-button{background:none;color:var(--brand);padding:0;border:0;text-decoration:underline}
#visitor-drawer{border:0;position:fixed;inset:0 0 0 auto;margin:0;height:100dvh;max-height:none;width:min(30rem,100%);max-width:none;padding:1.3rem;color:var(--ink);box-shadow:-10px 0 35px #09244c2a;animation:drawer-entry .25s ease;overflow:auto}#visitor-drawer::backdrop{background:#091d426b}#visitor-drawer li{padding:.45rem 0;border-bottom:1px solid var(--line)}@keyframes drawer-entry{from{transform:translateX(100%)}to{transform:translateX(0)}}
@media(prefers-reduced-motion:no-preference){.dashboard-metric{animation:panel-enter .42s both}.dashboard-metric:nth-child(2n){animation-delay:.05s}.dashboard-metric:nth-child(3n){animation-delay:.1s}@keyframes panel-enter{from{opacity:.3;transform:translateY(6px)}to{opacity:1;transform:none}}}
@media(max-width:1200px){.dashboard-grid{grid-template-columns:1fr 1fr}.analytics-breakdowns{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:850px){.shell,.shell[data-sidebar-closed]{grid-template-columns:1fr}.sidebar{height:auto;position:static}.shell[data-sidebar-closed]>.sidebar{display:none}.analytics-breakdowns{grid-template-columns:repeat(2,minmax(0,1fr))}.topbar{flex-wrap:wrap}.top-search{max-width:none}}
@media(max-width:570px){.dashboard-grid,.analytics-charts,.analytics-breakdowns{grid-template-columns:1fr}.top-search{order:3;flex-basis:100%}.topbar-right{gap:.35rem}.topbar a,.topbar summary{font-size:.85rem}.analytics-dates{align-items:stretch}.analytics-dates label{flex:1;min-width:6.5rem}}
.accommodation-bell {
    position: relative;
    display: inline-grid;
    place-items: center;
    flex: 0 0 2.75rem;
    min-block-size: 2.75rem;
    border: 1px solid #c2d8ce;
    border-radius: .75rem;
    background: #eff8f3;
    color: #143d2c;
}
.accommodation-bell:hover { background: #dceee3; }
.accommodation-bell:focus-visible { outline: 2px solid #146943; outline-offset: 3px; }
.accommodation-bell-count {
    position: absolute;
    inset-block-start: -.35rem;
    inset-inline-end: -.35rem;
    min-inline-size: 1.15rem;
    padding: .12rem .28rem;
    border: 1px solid #fff;
    border-radius: 2rem;
    background: #1b6245;
    color: #fff;
    font-size: .68rem;
    font-weight: 700;
    line-height: 1.2;
    text-align: center;
}
@media(prefers-reduced-motion:reduce){.shell,#visitor-drawer{transition:none;animation:none}}
@media(max-width:570px){
    .top-search input, .form-grid :is(input:not([type="checkbox"]):not([type="radio"]),select,textarea),
    .ac-admin-field :is(input,select,textarea){min-inline-size:0;font-size:1rem}
    .top-search :is(input,button), .wrap :is(button, .button){min-block-size:44px}
}
@media print{.sidebar,.topbar,.no-print,.pager,.skip,#visitor-drawer{display:none!important}.shell{display:block}.wrap{max-width:none;padding:0}.panel{break-inside:avoid}.dashboard-banner{background:none;color:#102040}.dashboard-banner p{color:#102040}}
@media(min-width:851px){.sidebar{background:linear-gradient(180deg,#051731 0%,#0b2d61 62%,#0b2d61b8 81%,#091d3d 100%),url('/media/community/hero-dji0916.webp') center bottom/auto 44% no-repeat,#091d3d}.sidebar nav{padding-bottom:2rem}}
@media(max-width:1140px){.dashboard-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.dashboard-grid>.panel{grid-column:auto}}
@media(max-width:570px){.dashboard-grid{grid-template-columns:1fr}}
#visitor-drawer dl{display:grid;grid-template-columns:auto minmax(0,1fr);gap:.45rem 1rem}#visitor-drawer dt{font-weight:700}#visitor-drawer dd{margin:0;overflow-wrap:anywhere}
.admin-blog-display fieldset{margin-block:1.2rem}.admin-blog-display [data-posts-preview]{margin-top:.8rem}
@media(min-width:1141px){.analytics-charts{grid-template-columns:1.2fr 1.1fr .7fr}}
[data-live-feed] .notification-row{padding:.45rem 0}[data-live-feed] p{margin:.15rem 0;font-size:.82rem;overflow-wrap:anywhere}
@media(max-width:850px){.sidebar nav{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,12rem),1fr));white-space:normal}.sidebar nav a{white-space:normal}.topbar-right{min-width:0;flex-wrap:wrap}.wrap>.panel{min-width:0}}
@media(max-width:430px){.topbar-right{margin-inline-start:0;gap:.4rem .65rem}.topbar-right details{max-width:100%;overflow-wrap:anywhere}.profile-menu{right:auto;left:0;max-width:calc(100vw - 2rem)}.dashboard-links{grid-template-columns:1fr}.analytics-search{flex-wrap:wrap;width:100%}.analytics-dates input{min-width:0}.admin-blog-display pre{white-space:pre-wrap;overflow-wrap:anywhere}.analytics-dates label{min-width:0}.live-chip{font-size:.78rem}}
</style>
