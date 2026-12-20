<style>
.ac-admin-calendar{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:.2rem;text-align:center}
.ac-admin-calendar>span{background:#f0f4fa;border:1px solid #e1e9f4;border-radius:.32rem;min-height:2.3rem;padding:.2rem .05rem;font-size:.85rem}
.ac-admin-calendar span small{display:block;font-size:.61rem;color:#4a607f}.ac-admin-calendar .occupied{background:#daf0e4;color:#125b36}
.ac-admin-room-cards{display:flex;gap:.55rem;overflow:auto;scroll-snap-type:x mandatory}.ac-admin-room-cards>article{flex:0 0 8.5rem;display:grid;gap:.25rem;scroll-snap-align:start;border:1px solid #dce5f5;border-radius:.5rem;overflow:hidden;padding:.45rem}.ac-admin-room-cards img{aspect-ratio:1.6;object-fit:cover;border-radius:.3rem;width:100%}
.ac-admin-group{display:grid;grid-template-columns:minmax(0,1fr);gap:.8rem;min-width:0}.ac-admin-field{display:grid;gap:.36rem;min-width:0;font-weight:600}.ac-admin-field small{font-weight:400}
.ac-admin-booking-grid{display:grid;grid-template-columns:minmax(0,1.7fr) minmax(13rem,1fr);gap:1rem;align-items:start}
.ac-admin-break{overflow-wrap:anywhere}.ac-admin-set{margin-top:1rem}.ac-admin-filter{display:flex;gap:.55rem;align-items:end;flex-wrap:wrap}
.ac-admin-filter label{max-width:100%;min-width:9rem}.ac-admin-inline{display:flex;flex-wrap:wrap;gap:.5rem;align-items:end}
.ac-admin-inline label{min-width:8rem}.ac-admin-table td{vertical-align:middle}
@media(max-width:680px){.ac-admin-booking-grid{grid-template-columns:1fr}.ac-admin-calendar span small{font-size:.52rem}.ac-admin-inline label{min-width:7rem}}
</style>
