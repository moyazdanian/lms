{{-- Shown at the top of every admin page when DEMO_MODE=true. --}}
<div
    role="status"
    style="
        display:flex; align-items:flex-start; gap:14px;
        margin:0 0 1.25rem; padding:16px 18px;
        border:1px solid rgba(245,158,11,.38);
        border-radius:14px;
        background:linear-gradient(135deg, rgba(245,158,11,.14), rgba(245,158,11,.05));
        color:#fef3c7;
        font-size:.875rem; line-height:1.55;
    "
>
    <span aria-hidden="true" style="
        display:inline-flex; align-items:center; justify-content:center;
        flex:none; width:30px; height:30px; border-radius:9px;
        background:rgba(245,158,11,.22); color:#fbbf24; font-size:16px;
    ">◆</span>

    <div>
        <div style="display:flex; flex-wrap:wrap; align-items:center; gap:10px; margin-bottom:2px;">
            <strong style="color:#fbbf24; font-size:.9rem; letter-spacing:.01em;">Read-only demo</strong>
            <span style="
                padding:2px 8px; border-radius:999px; font-size:.68rem;
                letter-spacing:.08em; text-transform:uppercase;
                background:rgba(245,158,11,.16); color:#fcd34d;
            ">Demo mode</span>
        </div>

        You can browse every screen and open any record, but create, edit, delete and save
        actions are disabled. Demo data and uploads are restored automatically every night
        at {{ \App\Support\DemoMode::resetTime() }} UTC.

        <div style="margin-top:8px; color:rgba(254,243,199,.72);">
            Want to try the student or instructor account instead?
            <a href="{{ url('/login') }}" style="color:#fcd34d; text-decoration:underline; text-underline-offset:2px;">
                Sign in from the storefront
            </a>.
        </div>
    </div>
</div>
