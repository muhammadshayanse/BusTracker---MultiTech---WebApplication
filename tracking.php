<?php
$pageTitle = 'Live Tracking';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
require_once __DIR__ . '/includes/tracking_data.php';

if (!isset($busesWithGPS) || !is_array($busesWithGPS)) {
    $busesWithGPS = [];
}
if (!isset($serviceOpen)) {
    $serviceOpen = false;
}
if (!isset($serviceMessage)) {
    $serviceMessage = 'Tracking service is currently unavailable.';
}

$appUrl = rtrim(APP_URL, '/');
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>
/* ═══════════════════════════════════════════════════════════════
   RBT Live Tracking — Premium Ultra-Modern UI v2
   Uber / Google Maps / High-end Transport App inspired
═══════════════════════════════════════════════════════════════ */

/* ── Header ── */
.trk-header{
    background:linear-gradient(135deg,#fff 0%,#FFF5F5 100%);
    border-bottom:1px solid rgba(211,47,47,.1);
    box-shadow:0 2px 16px rgba(211,47,47,.07);
}
.trk-title{font-weight:800;font-size:1.25rem;letter-spacing:-.3px}
.trk-sub{
    color:#9CA3AF;font-size:.82rem;margin-top:1px;
    display:flex;align-items:center;gap:5px;
}
.trk-sub-pulse{
    display:inline-block;width:6px;height:6px;border-radius:50%;
    background:#16a34a;animation:trkPulse 1.6s ease-in-out infinite;
}

/* Live badge */
.trk-live-dot{
    display:inline-block;width:8px;height:8px;border-radius:50%;
    background:#16a34a;animation:trkPulse 1.6s ease-in-out infinite;
}
.trk-live-label{font-size:.82rem;color:#16a34a;font-weight:600;letter-spacing:.1px}
.trk-live-badge{
    display:flex;align-items:center;gap:7px;
    background:linear-gradient(135deg,#fff,#FFF5F5);
    border:1.5px solid rgba(211,47,47,.15);
    border-radius:24px;
    padding:5px 14px;
    box-shadow:0 2px 12px rgba(211,47,47,.1);
}
.trk-buses-count{
    font-size:.78rem;font-weight:800;color:#D32F2F;
    background:rgba(211,47,47,.1);border-radius:12px;
    padding:1px 8px;
}
@keyframes trkPulse{
    0%,100%{box-shadow:0 0 0 0 rgba(22,163,74,.45)}
    50%{box-shadow:0 0 0 6px rgba(22,163,74,0)}
}

/* ── Main wrapper ── */
.trk-wrap{
    display:flex;
    height:calc(100vh - 130px);
    min-height:600px;
    overflow:hidden;
    background:#F8F9FA;
}

/* ══════════════════════════════════════════
   LEFT — Bus List Panel
══════════════════════════════════════════ */
.trk-bus-panel{
    width:280px;
    flex-shrink:0;
    background:#fff;
    border-right:1px solid #F0F0F0;
    display:flex;
    flex-direction:column;
    overflow:hidden;
    box-shadow:2px 0 12px rgba(0,0,0,.04);
    z-index:10;
}

.trk-bus-panel-header{
    padding:12px 14px;
    border-bottom:1px solid #F5F5F5;
    background:#fff;
}

/* Side search */
.trk-side-search-wrap{
    position:relative;
    display:flex;
    align-items:center;
}
.trk-side-search-icon{
    position:absolute;
    left:10px;
    color:#C0C0C0;
    font-size:.8rem;
    pointer-events:none;
    transition:color .2s;
}
.trk-side-search{
    width:100%;
    border:1.5px solid #EFEFEF;
    border-radius:10px;
    padding:8px 12px 8px 32px;
    font-size:.82rem;
    outline:none;
    background:#FAFAFA;
    color:#111827;
    transition:border-color .2s, background .2s, box-shadow .2s;
    font-family:inherit;
}
.trk-side-search:focus{
    border-color:#D32F2F;
    background:#fff;
    box-shadow:0 0 0 3px rgba(211,47,47,.08);
}
.trk-side-search:focus + .trk-side-search-icon,
.trk-side-search-wrap:focus-within .trk-side-search-icon{
    color:#D32F2F;
}

/* Panel label */
.trk-panel-label{
    font-size:.65rem;
    font-weight:700;
    text-transform:uppercase;
    letter-spacing:1px;
    color:#C0C0C0;
    padding:10px 14px 6px;
}

/* Bus list scroll */
.trk-bus-list{
    flex:1;
    overflow-y:auto;
    padding:4px 8px 8px;
}
.trk-bus-list::-webkit-scrollbar{width:4px}
.trk-bus-list::-webkit-scrollbar-track{background:transparent}
.trk-bus-list::-webkit-scrollbar-thumb{background:#EBEBEB;border-radius:4px}

/* Bus card */
.trk-bus-item{
    padding:11px 12px;
    border-radius:14px;
    margin-bottom:6px;
    cursor:pointer;
    transition:background .18s, box-shadow .2s, transform .15s;
    display:flex;
    align-items:center;
    gap:10px;
    border:1.5px solid transparent;
    position:relative;
    animation:cardFadeIn .35s ease both;
    background:#fff;
    box-shadow:0 1px 6px rgba(0,0,0,.04);
}
@keyframes cardFadeIn{
    from{opacity:0;transform:translateY(6px)}
    to{opacity:1;transform:translateY(0)}
}
.trk-bus-item:hover{
    background:#FFF5F5;
    box-shadow:0 4px 18px rgba(211,47,47,.12);
    transform:translateX(3px);
    border-color:rgba(211,47,47,.15);
}
.trk-bus-item.active{
    background:linear-gradient(135deg,#FFF5F5,#FFF0F0);
    border-color:#D32F2F;
    box-shadow:0 6px 24px rgba(211,47,47,.18);
}
/* Left red indicator bar */
.trk-bus-item.active::before{
    content:'';
    position:absolute;
    left:-8px; top:20%; bottom:20%;
    width:3px;
    background:#D32F2F;
    border-radius:0 3px 3px 0;
}

/* Status dot */
.trk-dot{
    width:9px;height:9px;
    border-radius:50%;
    flex-shrink:0;
    position:relative;
}
.dot-moving{
    background:#16a34a;
    box-shadow:0 0 0 0 rgba(22,163,74,.4);
    animation:dotPulse 1.6s ease-in-out infinite;
}
.dot-stopped{background:#F59E0B;box-shadow:0 0 0 3px rgba(245,158,11,.15)}
.dot-idle{background:#D1D5DB}

/* Sequential number badge on bus list items */
.trk-seq-num{
    width:22px;height:22px;
    border-radius:50%;
    background:#D32F2F;
    color:#fff;
    font-size:.72rem;
    font-weight:800;
    display:flex;
    align-items:center;
    justify-content:center;
    flex-shrink:0;
    font-family:system-ui,sans-serif;
    box-shadow:0 2px 6px rgba(211,47,47,.35);
    letter-spacing:-.3px;
}

/* Status label badges */
.trk-status-badge{
    font-size:.6rem;font-weight:700;border-radius:8px;
    padding:1px 6px;letter-spacing:.2px;flex-shrink:0;
}
.badge-ontime{background:#dcfce7;color:#16a34a}
.badge-delayed{background:#fee2e2;color:#D32F2F}
.badge-loading{background:#f3f4f6;color:#9CA3AF}
@keyframes dotPulse{
    0%,100%{box-shadow:0 0 0 0 rgba(22,163,74,.4)}
    50%{box-shadow:0 0 0 5px rgba(22,163,74,0)}
}

/* Bus info text */
.trk-bus-info{flex:1;min-width:0}
.trk-bus-num{
    font-weight:800;
    font-size:.88rem;
    color:#111827;
    letter-spacing:.2px;
    display:flex;align-items:center;gap:5px;
}
.trk-bus-route{
    color:#9CA3AF;
    font-size:.71rem;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
    margin-top:1px;
}
.trk-bus-speed{
    font-size:.71rem;
    font-weight:600;
    margin-top:3px;
    display:flex;
    align-items:center;
    gap:4px;
}

/* Occupancy badge */
.trk-bus-occ{
    font-size:.7rem;
    font-weight:700;
    color:#fff;
    background:#D32F2F;
    border-radius:20px;
    padding:2px 7px;
    flex-shrink:0;
    min-width:34px;
    text-align:center;
}
.trk-bus-occ.low{background:#16a34a}
.trk-bus-occ.mid{background:#F59E0B}

/* Loading skeleton */
.trk-skeleton{
    background:linear-gradient(90deg,#F5F5F5 25%,#EBEBEB 50%,#F5F5F5 75%);
    background-size:200% 100%;
    animation:shimmer 1.4s infinite;
    border-radius:6px;
}
@keyframes shimmer{
    0%{background-position:200% 0}
    100%{background-position:-200% 0}
}

/* Occupancy progress bar */
.trk-occ-bar-wrap{
    height:3px;background:#F0F0F0;border-radius:3px;
    margin-top:4px;overflow:hidden;
}
.trk-occ-bar{
    height:100%;border-radius:3px;
    background:linear-gradient(90deg,#16a34a,#22c55e);
    transition:width .6s ease;
}
.trk-occ-bar.mid{background:linear-gradient(90deg,#F59E0B,#FBBF24)}
.trk-occ-bar.high{background:linear-gradient(90deg,#D32F2F,#EF5350)}

/* ══════════════════════════════════════════
   CENTER — Map
══════════════════════════════════════════ */
.trk-map-wrap{
    flex:1;
    position:relative;
    overflow:hidden;
    min-height:600px;
}
#map{
    position:absolute;
    top:0;left:0;right:0;bottom:0;
    width:100%;height:100%;
    min-height:600px;
    z-index:1;
}

/* Floating search bar — glassmorphism */
.trk-map-search{
    position:absolute;
    top:16px;
    left:50%;
    transform:translateX(-50%);
    z-index:1000;
    width:340px;
    background:rgba(255,255,255,.95);
    backdrop-filter:blur(16px);
    -webkit-backdrop-filter:blur(16px);
    border-radius:16px;
    box-shadow:0 8px 32px rgba(0,0,0,.14), 0 1px 4px rgba(0,0,0,.06);
    border:1px solid rgba(255,255,255,.9);
    display:flex;
    align-items:center;
    gap:8px;
    padding:10px 14px;
    transition:box-shadow .25s;
}
.trk-map-search:focus-within{
    box-shadow:0 6px 32px rgba(211,47,47,.15), 0 1px 4px rgba(0,0,0,.06);
    border-color:rgba(211,47,47,.2);
}
.trk-map-search input{
    border:none;
    outline:none;
    flex:1;
    font-size:.88rem;
    color:#111827;
    background:transparent;
    font-family:inherit;
}
.trk-map-search input::placeholder{color:#C0C0C0}
.trk-search-icon{color:#C0C0C0;font-size:.85rem;flex-shrink:0;transition:color .2s}
.trk-map-search:focus-within .trk-search-icon{color:#D32F2F}
.trk-search-btn{
    background:linear-gradient(135deg,#D32F2F,#EF5350);
    color:#fff;
    border:none;
    border-radius:9px;
    padding:6px 14px;
    font-size:.78rem;
    font-weight:700;
    cursor:pointer;
    white-space:nowrap;
    transition:transform .15s, box-shadow .15s;
    box-shadow:0 2px 8px rgba(211,47,47,.3);
    font-family:inherit;
}
.trk-search-btn:hover{
    transform:translateY(-1px);
    box-shadow:0 4px 14px rgba(211,47,47,.4);
}
.trk-search-btn:active{transform:translateY(0)}

/* Follow bus button */
.trk-follow-btn{
    position:absolute;
    bottom:24px;
    right:16px;
    z-index:1000;
    background:linear-gradient(135deg,#D32F2F,#EF5350);
    color:#fff;
    border:none;
    border-radius:24px;
    padding:10px 20px;
    font-size:.82rem;
    font-weight:700;
    cursor:pointer;
    box-shadow:0 4px 24px rgba(211,47,47,.5), 0 0 0 0 rgba(211,47,47,.3);
    display:flex;
    align-items:center;
    gap:7px;
    transition:transform .15s, box-shadow .15s;
    font-family:inherit;
    animation:followPulse 2.5s ease-in-out infinite;
}
@keyframes followPulse{
    0%,100%{box-shadow:0 4px 24px rgba(211,47,47,.5),0 0 0 0 rgba(211,47,47,.25)}
    50%{box-shadow:0 4px 24px rgba(211,47,47,.5),0 0 0 8px rgba(211,47,47,0)}
}
.trk-follow-btn:hover{
    transform:translateY(-2px);
    box-shadow:0 8px 32px rgba(211,47,47,.6);
}

/* ══════════════════════════════════════════
   RIGHT — Detail Panel
══════════════════════════════════════════ */
.trk-detail-panel{
    width:300px;
    flex-shrink:0;
    background:#fff;
    border-left:1px solid #F0F0F0;
    overflow-y:auto;
    padding:16px;
    box-shadow:-2px 0 12px rgba(0,0,0,.04);
    z-index:10;
}
.trk-detail-panel::-webkit-scrollbar{width:4px}
.trk-detail-panel::-webkit-scrollbar-track{background:transparent}
.trk-detail-panel::-webkit-scrollbar-thumb{background:#EBEBEB;border-radius:4px}

/* Empty state */
.trk-empty-state{
    text-align:center;
    padding:3rem 1rem;
    color:#9CA3AF;
    animation:cardFadeIn .4s ease both;
}
.trk-empty-icon{
    font-size:2.8rem;
    display:block;
    margin-bottom:1rem;
    color:#F0F0F0;
}
.trk-empty-title{
    font-weight:700;
    font-size:.95rem;
    margin-bottom:.4rem;
    color:#6B7280;
}
.trk-empty-sub{font-size:.8rem;line-height:1.5}

/* Empty state bus placeholder */
.trk-empty-bus{
    width:100%;
    height:110px;
    background:linear-gradient(135deg,#FFF5F5,#FFF0F0);
    border-radius:14px;
    border:1.5px dashed rgba(211,47,47,.2);
    display:flex;
    align-items:center;
    justify-content:center;
    margin-bottom:20px;
    font-size:2.5rem;
}

/* Detail cards */
.dcard{
    background:#FAFAFA;
    border:1px solid #F0F0F0;
    border-radius:14px;
    padding:10px 12px;
    margin-bottom:8px;
    transition:box-shadow .2s, transform .15s;
}
.dcard:hover{box-shadow:0 4px 16px rgba(0,0,0,.08);transform:translateY(-1px)}

/* Bus tooltip on map */
.trk-bus-tooltip{
    background:rgba(17,24,39,.92);
    backdrop-filter:blur(8px);
    color:#fff;
    border-radius:10px;
    padding:7px 11px;
    font-size:.75rem;
    font-weight:600;
    box-shadow:0 4px 16px rgba(0,0,0,.3);
    border:1px solid rgba(255,255,255,.1);
    white-space:nowrap;
    pointer-events:none;
    line-height:1.5;
}
.trk-bus-tooltip strong{color:#EF9A9A;font-size:.82rem}
.trk-bus-tooltip .tt-speed{color:#4ADE80}
.trk-bus-tooltip .tt-stop{color:#FCD34D}
.dcard-label{
    font-size:.65rem;
    color:#9CA3AF;
    text-transform:uppercase;
    letter-spacing:.6px;
    margin-bottom:3px;
    font-weight:600;
}
.dcard-val{font-size:1.05rem;font-weight:800;color:#111827;line-height:1}
.dcard-unit{font-size:.65rem;color:#C0C0C0;margin-top:1px}

/* ── Timeline ── */
.tl-wrap{margin-top:4px}
.tl-row{display:flex;gap:10px;align-items:stretch}
.tl-spine{display:flex;flex-direction:column;align-items:center;width:18px;flex-shrink:0}
.tl-dot{width:14px;height:14px;border-radius:50%;flex-shrink:0;margin-top:2px;border:2px solid transparent}
.tl-line{width:2px;flex:1;min-height:20px;margin:2px 0}
.tl-body{padding-bottom:14px;flex:1;min-width:0}
.tl-body.last{padding-bottom:0}
.tl-name{font-size:.82rem;font-weight:600;color:#111827}
.tl-name.done{color:#C0C0C0}
.tl-name.current{font-weight:800}
.tl-name.dest{color:#D32F2F;font-weight:700}
.tl-badge{font-size:.62rem;border-radius:10px;padding:1px 7px;margin-left:4px;font-weight:700}
.tl-eta{font-size:.7rem;color:#C0C0C0;margin-top:2px}

/* ── Leaflet overrides ── */
.leaflet-popup-content-wrapper{
    border-radius:16px;
    box-shadow:0 12px 40px rgba(0,0,0,.16);
    border:1px solid #F0F0F0;
}
.leaflet-popup-content{margin:12px 14px;font-family:inherit}
.trk-stop-tip{
    background:#111827;
    color:#fff;
    border:none;
    border-radius:8px;
    font-size:.76rem;
    font-weight:600;
    padding:5px 10px;
    box-shadow:0 3px 10px rgba(0,0,0,.25);
}
.trk-stop-tip::before{border-top-color:#111827}

/* ══════════════════════════════════════════════════════════════
   DARK THEME — Live Tracking Page
   All rules scoped to body.dark-theme — map is untouched
══════════════════════════════════════════════════════════════ */

/* Page background */
body.dark-theme .trk-header{
    background:#161B22;
    border-bottom:1px solid #2B313A;
    box-shadow:0 2px 20px rgba(0,0,0,.4);
    backdrop-filter:blur(12px);
    -webkit-backdrop-filter:blur(12px);
}
body.dark-theme .trk-title{color:#F5F5F5}
body.dark-theme .trk-sub{color:#9CA3AF}

/* LIVE badge */
body.dark-theme .trk-live-badge{
    background:rgba(22,27,34,.9);
    border:1.5px solid #2B313A;
    box-shadow:0 2px 12px rgba(0,0,0,.4);
}
body.dark-theme .trk-live-label{color:#4ADE80}
body.dark-theme .trk-live-dot{background:#4ADE80;box-shadow:0 0 8px rgba(74,222,128,.6)}
body.dark-theme .trk-sub-pulse{background:#4ADE80;box-shadow:0 0 6px rgba(74,222,128,.5)}
body.dark-theme .trk-buses-count{
    background:rgba(255,77,79,.15);
    color:#FF6B6B;
}

/* Main wrapper */
body.dark-theme .trk-wrap{background:#0F1115}

/* ── Left Bus Panel ── */
body.dark-theme .trk-bus-panel{
    background:#161B22;
    border-right:1px solid #2B313A;
    box-shadow:2px 0 16px rgba(0,0,0,.3);
}
body.dark-theme .trk-bus-panel-header{
    background:#161B22;
    border-bottom:1px solid #2B313A;
}
body.dark-theme .trk-panel-label{color:#4B5563}

/* Side search */
body.dark-theme .trk-side-search{
    background:#1E242D;
    border-color:#2B313A;
    color:#F5F5F5;
}
body.dark-theme .trk-side-search::placeholder{color:#9CA3AF}
body.dark-theme .trk-side-search:focus{
    background:#252D38;
    border-color:#FF4D4F;
    box-shadow:0 0 0 3px rgba(255,77,79,.12);
}
body.dark-theme .trk-side-search-icon{color:#4B5563}
body.dark-theme .trk-side-search-wrap:focus-within .trk-side-search-icon{color:#FF4D4F}

/* Bus list scrollbar */
body.dark-theme .trk-bus-list::-webkit-scrollbar-thumb{background:#2B313A}

/* Bus cards */
body.dark-theme .trk-bus-item{
    background:#1E242D;
    border-color:transparent;
    box-shadow:0 1px 6px rgba(0,0,0,.2);
}
body.dark-theme .trk-bus-item:hover{
    background:#252D38;
    border-color:rgba(255,77,79,.2);
    box-shadow:0 4px 18px rgba(0,0,0,.35);
}
body.dark-theme .trk-bus-item.active{
    background:linear-gradient(135deg,rgba(255,77,79,.18),rgba(255,77,79,.1));
    border-color:#FF4D4F;
    box-shadow:0 6px 24px rgba(255,77,79,.2);
}
body.dark-theme .trk-bus-item.active::before{background:#FF4D4F}
body.dark-theme .trk-bus-num{color:#F5F5F5}
body.dark-theme .trk-bus-route{color:#9CA3AF}
body.dark-theme .trk-bus-speed{color:#9CA3AF}
body.dark-theme .trk-seq-num{background:#FF4D4F;box-shadow:0 2px 6px rgba(255,77,79,.35)}

/* Status badges */
body.dark-theme .badge-ontime{background:rgba(74,222,128,.12);color:#4ADE80}
body.dark-theme .badge-delayed{background:rgba(255,77,79,.12);color:#FF6B6B}
body.dark-theme .badge-loading{background:rgba(156,163,175,.1);color:#9CA3AF}

/* Occupancy bar track */
body.dark-theme .trk-occ-bar-wrap{background:#2B313A}

/* Skeleton shimmer */
body.dark-theme .trk-skeleton{
    background:linear-gradient(90deg,#1E242D 25%,#252D38 50%,#1E242D 75%);
    background-size:200% 100%;
}

/* ── Floating map search bar ── */
body.dark-theme .trk-map-search{
    background:rgba(22,27,34,.95);
    border:1px solid #2B313A;
    box-shadow:0 8px 32px rgba(0,0,0,.5);
}
body.dark-theme .trk-map-search:focus-within{
    border-color:rgba(255,77,79,.35);
    box-shadow:0 6px 32px rgba(255,77,79,.15);
}
body.dark-theme .trk-map-search input{color:#F5F5F5}
body.dark-theme .trk-map-search input::placeholder{color:#9CA3AF}
body.dark-theme .trk-search-icon{color:#9CA3AF}
body.dark-theme .trk-map-search:focus-within .trk-search-icon{color:#FF4D4F}
body.dark-theme .trk-search-btn{
    background:linear-gradient(135deg,#FF4D4F,#FF6B57);
    box-shadow:0 2px 10px rgba(255,77,79,.35);
}
body.dark-theme .trk-search-btn:hover{
    box-shadow:0 4px 18px rgba(255,77,79,.5);
}

/* ── Right Detail Panel ── */
body.dark-theme .trk-detail-panel{
    background:#161B22;
    border-left:1px solid #2B313A;
    box-shadow:-2px 0 16px rgba(0,0,0,.3);
}
body.dark-theme .trk-detail-panel::-webkit-scrollbar-thumb{background:#2B313A}

/* Empty state */
body.dark-theme .trk-empty-state{color:#9CA3AF}
body.dark-theme .trk-empty-icon{color:#2B313A}
body.dark-theme .trk-empty-title{color:#6B7280}
body.dark-theme .trk-empty-bus{
    background:linear-gradient(135deg,rgba(255,77,79,.08),rgba(255,77,79,.04));
    border-color:rgba(255,77,79,.2);
}

/* Detail cards */
body.dark-theme .dcard{
    background:#1E242D;
    border:1px solid #2B313A;
    box-shadow:0 1px 6px rgba(0,0,0,.2);
}
body.dark-theme .dcard:hover{
    box-shadow:0 4px 16px rgba(0,0,0,.35);
    border-color:#2B313A;
}
body.dark-theme .dcard-label{color:#9CA3AF}
body.dark-theme .dcard-val{color:#F5F5F5}
body.dark-theme .dcard-unit{color:#4B5563}

/* Timeline */
body.dark-theme .tl-name{color:#F5F5F5}
body.dark-theme .tl-name.done{color:#4B5563}
body.dark-theme .tl-name.dest{color:#FF6B6B}
body.dark-theme .tl-eta{color:#4B5563}

/* Inline-style overrides for detail panel dynamic HTML */
body.dark-theme .trk-detail-panel [style*="border-bottom:1px solid #E5E7EB"]{
    border-bottom-color:#2B313A !important;
}
body.dark-theme .trk-detail-panel [style*="color:#6B7280"]{
    color:#9CA3AF !important;
}
body.dark-theme .trk-detail-panel [style*="color:#111827"]{
    color:#F5F5F5 !important;
}
body.dark-theme .trk-detail-panel [style*="background:#FAFAFA"]{
    background:#1E242D !important;
    border-color:#2B313A !important;
    color:#9CA3AF !important;
}
body.dark-theme .trk-detail-panel [style*="background:#F9FAFB"]{
    background:rgba(74,222,128,.08) !important;
    border-color:rgba(74,222,128,.2) !important;
}
body.dark-theme .trk-detail-panel [style*="background:#fffbeb"]{
    background:rgba(245,158,11,.08) !important;
    border-color:rgba(245,158,11,.2) !important;
}
body.dark-theme .trk-detail-panel [style*="background:#f0fdf4"]{
    background:rgba(74,222,128,.08) !important;
    border-color:rgba(74,222,128,.2) !important;
}
body.dark-theme .trk-detail-panel [style*="background:#fee2e2"]{
    background:rgba(255,77,79,.1) !important;
    border-color:rgba(255,77,79,.25) !important;
}
body.dark-theme .trk-detail-panel [style*="background:#dbeafe"]{
    background:rgba(37,99,235,.12) !important;
    border-color:rgba(37,99,235,.25) !important;
}
body.dark-theme .trk-detail-panel [style*="background:#dcfce7"]{
    background:rgba(74,222,128,.12) !important;
    border-color:rgba(74,222,128,.25) !important;
}
/* Show All Buses button */
body.dark-theme .trk-detail-panel button[style*="background:#FAFAFA"]{
    background:#1E242D !important;
    border-color:#2B313A !important;
    color:#9CA3AF !important;
}
body.dark-theme .trk-detail-panel button[style*="background:#FAFAFA"]:hover{
    background:#252D38 !important;
    color:#F5F5F5 !important;
}
/* Route timeline section label */
body.dark-theme .trk-detail-panel [style*="color:#6B7280;margin-bottom:10px"]{
    color:#4B5563 !important;
}

/* Leaflet popup override */
body.dark-theme .leaflet-popup-content-wrapper{
    background:#1E242D;
    border:1px solid #2B313A;
    box-shadow:0 12px 40px rgba(0,0,0,.5);
    color:#F5F5F5;
}
body.dark-theme .leaflet-popup-tip{background:#1E242D}
body.dark-theme .leaflet-popup-close-button{color:#9CA3AF !important}

/* ── Bus card selection transitions ── */
.trk-bus-item {
    transition: background .18s ease, box-shadow .2s ease,
                transform .18s ease, border-color .18s ease,
                opacity .22s ease;
}
.trk-bus-item.active {
    opacity: 1 !important;
    transform: translateX(3px) !important;
}

/* ── Responsive ── */
@media(max-width:991px){
    .trk-wrap{flex-direction:column;height:auto}
    .trk-bus-panel{width:100%;height:170px;flex-direction:row}
    .trk-bus-panel-header{width:200px;flex-shrink:0;border-right:1px solid #F5F5F5;border-bottom:none}
    body.dark-theme .trk-bus-panel-header{border-right-color:#2B313A}
    .trk-panel-label{display:none}
    .trk-bus-list{display:flex;flex-direction:row;overflow-x:auto;overflow-y:hidden;padding:6px}
    .trk-bus-item{min-width:170px;border-radius:10px;margin-bottom:0;margin-right:6px}
    .trk-bus-item.active::before{display:none}
    .trk-map-wrap{height:480px;min-height:480px}
    #map{min-height:480px}
    .trk-detail-panel{width:100%}
    .trk-map-search{width:88%}
}
</style>

<?php require_once 'includes/tracking_ui.php'; ?>

<!-- Global data -->
<script>
window.ALL_BUSES = <?= json_encode(array_values($busesWithGPS), JSON_UNESCAPED_UNICODE) ?>;
(function(){
    var appPath = <?= json_encode(parse_url($appUrl, PHP_URL_PATH) ?: '') ?>;
    if (typeof window !== 'undefined' && window.location) {
        var origin = window.location.origin || (window.location.protocol + '//' + window.location.host);
        window.APP_URL = origin + appPath;
    } else {
        window.APP_URL = <?= json_encode($appUrl) ?>;
    }
})();
window.SERVICE_OPEN = <?= json_encode($serviceOpen) ?>;
window.SERVICE_MESSAGE = <?= json_encode($serviceMessage) ?>;
</script>

<!-- Leaflet JS -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<!-- Tracking modules -->
<script src="<?= $appUrl ?>/assets/js/routes.js?v=<?= time() ?>"></script>
<script src="<?= $appUrl ?>/assets/js/eta.js?v=<?= time() ?>"></script>
<script src="<?= $appUrl ?>/assets/js/stops.js?v=<?= time() ?>"></script>
<script src="<?= $appUrl ?>/assets/js/animation.js?v=<?= time() ?>"></script>
<script src="<?= $appUrl ?>/assets/js/ui.js?v=<?= time() ?>"></script>
<script src="<?= $appUrl ?>/assets/js/gps.js?v=<?= time() ?>"></script>
<script src="<?= $appUrl ?>/assets/js/tracking.js?v=<?= time() ?>"></script>

<?php require_once 'includes/footer.php'; ?>
