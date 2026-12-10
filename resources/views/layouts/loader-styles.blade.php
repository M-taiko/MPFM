{{-- Inline critical styles keep the first paint dark, before theme assets load. --}}
<style>
    html, body { background-color: #080f1b !important; }
    #global-loader {
        position: fixed; inset: 0; z-index: 50000;
        width: 100%; height: 100%; margin: 0;
        display: grid; place-items: center; text-align: center;
        background: #080f1b !important; color: #e8eefc;
    }
    .ofs-loader-content { display: flex; flex-direction: column; align-items: center; padding: 24px; }
    .ofs-loader-mark { position: relative; width: 120px; height: 120px; display: grid; place-items: center; }
    .ofs-loader-mark::before {
        content: ''; position: absolute; inset: -12px; border-radius: 50%;
        border: 1px solid rgba(34, 211, 238, .12);
        border-top-color: rgba(34, 211, 238, .65); border-right-color: rgba(59, 130, 246, .3);
        animation: ofs-loader-orbit 3s linear infinite;
    }
    .ofs-loader-logo {
        display: block; width: 104px; height: 104px; border-radius: 24px;
        box-shadow: 0 0 24px rgba(34, 211, 238, .12);
        animation: ofs-loader-breathe 2.6s ease-in-out infinite;
    }
    .ofs-loader-wm { display: block; width: min(420px, 82vw); height: auto; filter: drop-shadow(0 0 26px rgba(34, 211, 238, .22)); }
    .ofs-loader-caption { margin-top: 14px; font: 400 11px/1.5 system-ui, sans-serif; letter-spacing: .18em; text-transform: uppercase; color: #8da4bf; }
    .ofs-loader-dots { display: flex; gap: 7px; margin-top: 24px; }
    .ofs-loader-dots i { width: 4px; height: 4px; border-radius: 50%; background: #22d3ee; opacity: .3; animation: ofs-loader-dot 1.6s ease-in-out infinite; }
    .ofs-loader-dots i:nth-child(2) { animation-delay: .2s; }
    .ofs-loader-dots i:nth-child(3) { animation-delay: .4s; }
    @keyframes ofs-loader-orbit { to { transform: rotate(360deg); } }
    @keyframes ofs-loader-breathe { 0%, 100% { transform: scale(.97); opacity: .85; } 50% { transform: scale(1); opacity: 1; } }
    @keyframes ofs-loader-dot { 0%, 100% { opacity: .25; } 50% { opacity: .85; } }
    @media (prefers-reduced-motion: reduce) {
        .ofs-loader-mark::before, .ofs-loader-logo, .ofs-loader-dots i { animation: none; }
    }
</style>
