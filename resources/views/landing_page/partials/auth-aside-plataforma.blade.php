<link rel="stylesheet" href="{{ asset('css/plataforma-login.css') }}?v={{ filemtime(public_path('css/plataforma-login.css')) }}">
<aside class="platform-login-aside hidden lg:flex" aria-labelledby="platform-login-titulo">
    <div class="platform-login-aside__inner">
        <x-brand-lockup href="/inicio" size="lg" />

        <div class="platform-login-aside__visual" aria-hidden="true">
            <svg viewBox="0 0 420 270" fill="none" stroke-linecap="round" stroke-linejoin="round">
                <path d="M45 125h34M318 78h44v106M181 225h100" stroke="var(--pl-line)" stroke-width="1.5" stroke-dasharray="4 6"/>
                <circle cx="43" cy="125" r="5" fill="var(--pl-surface)" stroke="var(--pl-line)" stroke-width="1.5"/>
                <rect x="61" y="59" width="227" height="159" rx="14" transform="rotate(-6 61 59)" fill="var(--pl-folder)" stroke="var(--pl-line)" stroke-width="1.5"/>
                <rect x="84" y="29" width="220" height="179" rx="14" fill="var(--pl-surface)" stroke="var(--pl-line)" stroke-width="1.5"/>
                <path d="M84 70h220" stroke="var(--pl-line)" stroke-width="1.5"/>
                <rect x="103" y="43" width="14" height="14" rx="4" fill="var(--pl-soft)"/>
                <path d="m107 50 2 2 4-5" stroke="var(--pl-accent)" stroke-width="1.7"/>
                <rect x="128" y="47" width="75" height="6" rx="3" fill="var(--pl-accent)" opacity=".8"/>
                <rect x="104" y="90" width="103" height="7" rx="3.5" fill="var(--pl-accent)"/>
                <rect x="104" y="107" width="146" height="5" rx="2.5" fill="var(--pl-line)"/>
                <rect x="104" y="121" width="115" height="5" rx="2.5" fill="var(--pl-line)"/>
                <rect x="104" y="146" width="54" height="35" rx="7" fill="var(--pl-soft)"/>
                <path d="M118 171v-9m10 9v-14m10 14v-19" stroke="var(--pl-accent)" stroke-width="2"/>
                <rect x="172" y="149" width="68" height="5" rx="2.5" fill="var(--pl-line)"/>
                <rect x="172" y="164" width="49" height="5" rx="2.5" fill="var(--pl-line)"/>
                <circle cx="306" cy="62" r="26" fill="var(--pl-accent)" stroke="var(--pl-bg)" stroke-width="6"/>
                <path d="m296 62 7 7 13-14" stroke="var(--pl-on-accent)" stroke-width="2.5"/>
                <rect x="265" y="133" width="123" height="105" rx="14" fill="var(--pl-surface)" stroke="var(--pl-line)" stroke-width="1.5"/>
                <rect x="281" y="149" width="65" height="5" rx="2.5" fill="var(--pl-accent)"/>
                <path d="M286 172v40" stroke="var(--pl-line)" stroke-width="1.5"/>
                <circle cx="286" cy="173" r="4" fill="var(--pl-accent)"/>
                <circle cx="286" cy="192" r="4" fill="var(--pl-folder)" stroke="var(--pl-accent)" stroke-width="1.5"/>
                <circle cx="286" cy="211" r="4" fill="var(--pl-folder)" stroke="var(--pl-accent)" stroke-width="1.5"/>
                <path d="M300 173h61M300 192h47M300 211h56" stroke="var(--pl-line)" stroke-width="4"/>
                <circle cx="105" cy="203" r="31" fill="var(--pl-surface)" stroke="var(--pl-accent)" stroke-width="2.5"/>
                <circle cx="105" cy="203" r="22" fill="var(--pl-soft)"/>
                <path d="m128 227 22 21" stroke="var(--pl-accent)" stroke-width="7"/>
                <path d="M96 203h18m-9-9v18" stroke="var(--pl-accent)" stroke-width="2"/>
            </svg>
            <div class="platform-login-aside__areas"><span>Consultas</span><i></i><span>Processos</span><i></i><span>Escritório</span></div>
        </div>

        <h2 id="platform-login-titulo">Mais contexto.<br><span>Mais clareza para decidir.</span></h2>
        <p>Consulte pessoas e empresas, acompanhe processos e organize seus documentos. Reúna as informações da sua análise e siga com o trabalho em um só lugar.</p>
        <div class="platform-login-aside__seal"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3 4 6v6c0 5 8 9 8 9s8-4 8-9V6l-8-3Z"/><path stroke-linecap="round" stroke-linejoin="round" d="m8 12 3 3 5-6"/></svg><span>Informação com origem. Trabalho com continuidade.</span></div>
    </div>
</aside>
