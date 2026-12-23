@once
{{-- A navegação e a home usam o mesmo conjunto, inclusive na renderização parcial. --}}
<svg xmlns="http://www.w3.org/2000/svg" class="icones-assuntos" width="0" height="0" aria-hidden="true" focusable="false">
    <symbol id="od-cat-pessoas" viewBox="0 0 48 48">
        <circle fill="#85baff" cx="34" cy="17" r="7"/>
        <path fill="#4386f4" d="M20 42c0-10 6-16 14-16 7 0 12 6 12 13a3 3 0 0 1-3 3Z"/>
        <path fill="#eff6ff" d="M1 40a18 18 0 0 1 36 0v3H1Z"/>
        <path fill="#173873" d="M3 42a16 16 0 0 1 32 0Z"/>
        <path fill="#2864ec" d="M3 42a16 16 0 0 1 22-15L14 42Z"/>
        <circle fill="#173873" stroke="#eff6ff" stroke-width="2" cx="19" cy="14" r="11"/>
        <path fill="#427ff7" d="M12 21A10 10 0 0 1 25 6Z"/>
    </symbol>
    <symbol id="od-cat-empresas" viewBox="0 0 48 48">
        <path fill="#82b8ff" d="m27 18 8-4 10 4v23H27Z"/>
        <path fill="#3275ef" d="M35 14v27H22V19Z"/>
        <path fill="#173873" d="M4 12 22 3l9 5v34H4Z"/>
        <path fill="#2864ec" d="M4 12 22 3v39H4Z"/>
        <path d="m8 16 10-5M8 23l10-5M8 30l10-5m-10 12 10-5M26 13v20m13-10 2 1m-2 5 2 1m-2 5 2 1" fill="none" stroke="#eff6ff" stroke-width="2.5" stroke-linecap="round"/>
        <path d="M2 42h44" stroke="#173873" stroke-width="3" stroke-linecap="round"/>
    </symbol>
    <symbol id="od-cat-imoveis" viewBox="0 0 48 48">
        <path fill="#85baff" d="M28 8h9l10 15v3H28Z"/>
        <path fill="#2864ec" d="m5 23 13-15h11l-3 33H5Z"/>
        <path fill="#93c7ff" d="M27 41V25h18v16Z"/>
        <path fill="#173873" d="M2 24 16 6h16l14 18H31L20 11 8 27H2Z"/>
        <path fill="#2864ec" d="M19 6h14l13 17H32Z"/>
        <path d="m6 26 13-17 13 17v15H6Z" fill="#387df5"/>
        <path d="M11 41V28h9v13" fill="#173873"/>
        <path d="M22 27h6v6h-6zm13 0h6v6h-6Z" fill="#f4f9ff"/>
        <path d="M3 42h43" stroke="#173873" stroke-width="3" stroke-linecap="round"/>
    </symbol>
    <symbol id="od-cat-juridico" viewBox="0 0 48 48">
        <path fill="#88beff" d="M6 18h36v19H6Z"/>
        <path d="M9 18v19m10-19v19m10-19v19m10-19v19" stroke="#255fe1" stroke-width="5"/>
        <path d="M14 18v19m10-19v19m10-19v19" stroke="#eff6ff" stroke-width="3"/>
        <path fill="#173873" d="M2 14 24 3l22 11v4H2Zm4 22h36v4h4v4H2v-4h4Z"/>
        <path fill="#387df5" d="M2 14 24 3l5 2.5L20 18H2ZM6 36h36v4H6Z"/>
        <circle fill="#eff6ff" cx="24" cy="12" r="2.4"/>
    </symbol>
    <symbol id="od-cat-dividas" viewBox="0 0 48 48">
        <path fill="#84b8ff" d="M13 7h21l8 8v23a4 4 0 0 1-4 4H13Z"/>
        <path fill="#173873" d="M6 7a4 4 0 0 1 4-4h15l10 10v27a4 4 0 0 1-4 4H6Z"/>
        <path fill="#316ff1" d="M6 40V7a4 4 0 0 1 4-4h15l8 9Z"/>
        <path fill="#9bcaff" d="M25 3v8a2 2 0 0 0 2 2h8Z"/>
        <path d="M12 17h15m-15 6h12m-12 6h6" stroke="#f0f7ff" stroke-width="2.6" stroke-linecap="round"/>
        <circle fill="#fdad54" stroke="#fff" stroke-width="2" cx="35" cy="34" r="11"/>
        <path d="M35 28v7m0 5v-.3" stroke="#173873" stroke-width="3" stroke-linecap="round"/>
    </symbol>
    <symbol id="od-cat-veiculos" viewBox="0 0 48 48">
        <path fill="#173873" d="M5 26h8v13a3 3 0 0 1-3 3H8a3 3 0 0 1-3-3Zm30 0h8v13a3 3 0 0 1-3 3h-2a3 3 0 0 1-3-3Z"/>
        <path fill="#2864ec" d="m6 20 4-10a5 5 0 0 1 5-3h18a5 5 0 0 1 5 3l4 10 4 5v9a3 3 0 0 1-3 3H5a3 3 0 0 1-3-3v-9Z"/>
        <path fill="#193979" d="m10 20 3-8a2 2 0 0 1 2-1h18a2 2 0 0 1 2 1l3 8Z"/>
        <path fill="#99c8ff" d="m10 20 3-8a2 2 0 0 1 2-1h11l-7 9Zm14 0 7-9h2l-7 9Z"/>
        <path d="m7 27 7 1m20 0 7-1" stroke="#eff6ff" stroke-width="4" stroke-linecap="round"/>
        <path d="M20 32h8" stroke="#173873" stroke-width="3.5" stroke-linecap="round"/>
    </symbol>
    <symbol id="od-cat-catalogo" viewBox="0 0 28 28" fill="none">
        <rect x="1" y="1" width="11" height="11" rx="3" fill="#dbeaff"/>
        <rect x="15" y="1" width="11" height="11" rx="3" fill="#75b5ff"/>
        <rect x="1" y="15" width="11" height="11" rx="3" fill="#75b5ff"/>
        <path d="m23 23 3.5 3.5" stroke="#9bcaff" stroke-width="2.5" stroke-linecap="round"/>
        <circle cx="19.8" cy="19.8" r="4.6" stroke="#f4faff" stroke-width="2.4"/>
    </symbol>
</svg>
@endonce
