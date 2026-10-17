<section class="portal-entry">
    <span class="portal-eyebrow">Uma conta, dois espaços</span>
    <h1>Como você quer usar a OficialData?</h1>
    <p>Escolha seu espaço de trabalho. Seu login, saldo e cota continuam os mesmos.</p>
    <div class="portal-entry-grid">
        <form class="portal-card" method="POST" action="{{ $portalEscolha }}">
            @csrf<input type="hidden" name="espaco" value="plataforma">
            <span class="portal-entry-icon" aria-hidden="true">◫</span><h2>Plataforma</h2>
            <p>Consulte fontes oficiais, acompanhe processos e organize a rotina do escritório.</p>
            <button class="portal-btn" type="submit">Entrar na plataforma <span aria-hidden="true">→</span></button>
        </form>
        <form class="portal-card portal-card--accent" method="POST" action="{{ $portalEscolha }}">
            @csrf<input type="hidden" name="espaco" value="api">
            <span class="portal-entry-icon" aria-hidden="true">&lt;/&gt;</span><h2>API</h2>
            <p>Integre seu sistema, gerencie tokens e acompanhe as chamadas e os gastos da integração.</p>
            <button class="portal-btn portal-btn--primary" type="submit">Entrar no espaço API <span aria-hidden="true">→</span></button>
        </form>
    </div>
    <p class="portal-note">O login abre a plataforma. Para acessar a API, use o botão Espaço API ou entre pelo endereço da API.</p>
</section>
