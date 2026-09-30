@push('structured-data')
    @include('landing_page.partials.breadcrumb-schema', [
        'trail' => [
            ['name' => 'Início', 'url' => url('/')],
            ['name' => 'Contato Comercial', 'url' => url('/agendar')],
        ],
    ])
@endpush

{{--
    Contato comercial (2026-08-19 — redesenho).

    Esta tela é a ÚNICA de `landing_page/auth/` que continua no `layouts/public`, e de propósito:
    ela não é fluxo de autenticação, é página de venda — o trabalho dela é mandar o visitante para
    preços, dúvidas, cadastro ou WhatsApp. Tirar o header (como fizemos no login, no cadastro, na
    recuperação de senha e no convite) tiraria justamente as saídas que ela existe para oferecer.

    O que mudou: a página falava o dialeto DANFE da área logada (cartão cinza, cabeçalho
    `gray-50`, selo cinza, rótulos `uppercase` de 10px) dentro de um site que é navy + Fraunces +
    CTA amarelo. Agora usa o vocabulário do site público (`od-section`, `od-shell`, `od-kicker`,
    `od-heading`, `od-lead`, `od-button`), que é o mesmo de `/precos` e da home.

    Os cartões usam `style` com os tokens `--od-*` em vez de classes novas: classe Tailwind
    inédita não sai no `public/build` servido e falha calada (ver `project-tailwind-classe-nova-exige-build`).
--}}

<section id="contato-comercial" class="od-section" style="background: var(--od-paper)">
    <div class="od-shell">

        @if(session('contact_notice'))
            <div style="margin-bottom: 32px; border: 1px solid var(--od-line); border-left: 3px solid var(--od-yellow-500); border-radius: var(--od-radius-sm); background: var(--od-paper-muted); padding: 16px 20px">
                <p style="margin: 0; color: var(--od-muted); font-size: 14px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase">Atualização do fluxo</p>
                <p style="margin: 8px 0 0; color: var(--od-ink); font-size: 15px; line-height: 1.6">{{ session('contact_notice') }}</p>
            </div>
        @endif

        <span class="od-kicker">Contato comercial</span>
        <h1 class="od-heading od-heading--compact">Fale com quem<br>opera a plataforma.</h1>
        <p class="od-lead">
            Dúvida sobre preço, sobre uma fonte específica ou sobre como isso encaixa na sua rotina?
            Chame no WhatsApp ou mande um e-mail — respondemos pelo mesmo canal.
            Esta página não agenda horário automaticamente e não cria conta.
        </p>

        <div style="display: grid; gap: 20px; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); margin-top: clamp(38px, 5vw, 56px)">
            <a href="{{ $whatsAppUrl ?? config('support.comercial_whatsapp_url') }}"
               target="_blank"
               rel="noopener"
               style="display: block; border: 1px solid var(--od-line); border-radius: var(--od-radius-md); background: var(--od-paper); padding: 26px; text-decoration: none; box-shadow: var(--od-shadow)">
                <span style="display: block; color: var(--od-blue-700); font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace; font-size: 14px; font-weight: 750; letter-spacing: .16em; text-transform: uppercase">WhatsApp</span>
                <span style="display: block; margin-top: 10px; color: var(--od-ink); font-family: 'Fraunces', Georgia, serif; font-size: 26px; font-weight: 600; letter-spacing: -0.03em">{{ config('support.comercial_telefone') }}</span>
                <span style="display: block; margin-top: 10px; color: var(--od-muted); font-size: 15px; line-height: 1.6">Canal principal para contato comercial e dúvidas rápidas.</span>
            </a>

            <a href="mailto:{{ \App\Support\Marca::emailContato() }}"
               style="display: block; border: 1px solid var(--od-line); border-radius: var(--od-radius-md); background: var(--od-paper); padding: 26px; text-decoration: none; box-shadow: var(--od-shadow)">
                <span style="display: block; color: var(--od-blue-700); font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace; font-size: 14px; font-weight: 750; letter-spacing: .16em; text-transform: uppercase">E-mail</span>
                <span style="display: block; margin-top: 10px; color: var(--od-ink); font-family: 'Fraunces', Georgia, serif; font-size: 26px; font-weight: 600; letter-spacing: -0.03em; overflow-wrap: anywhere">{{ \App\Support\Marca::emailContato() }}</span>
                <span style="display: block; margin-top: 10px; color: var(--od-muted); font-size: 15px; line-height: 1.6">Mande o contexto da sua operação e retornamos pelo canal informado.</span>
            </a>
        </div>

        <div style="margin-top: 24px; border: 1px solid var(--od-line); border-radius: var(--od-radius-md); background: var(--od-paper-muted); padding: 26px">
            <p style="margin: 0 0 14px; color: var(--od-blue-700); font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace; font-size: 14px; font-weight: 750; letter-spacing: .16em; text-transform: uppercase">Quando vale a conversa</p>
            <ul style="margin: 0; padding: 0; list-style: none; display: grid; gap: 12px">
                @foreach([
                    'Dimensionar saldo e assinatura para o seu volume de consultas.',
                    'Saber se a fonte que você precisa está no catálogo — e quanto custa a chamada.',
                    'Entender SPED, monitoramento processual, clearance e compliance na sua rotina.',
                ] as $motivo)
                    <li style="display: flex; gap: 12px; color: var(--od-ink); font-size: 16px; line-height: 1.6">
                        <span aria-hidden="true" style="flex-shrink: 0; color: var(--od-success); font-weight: 700">→</span>
                        <span>{{ $motivo }}</span>
                    </li>
                @endforeach
            </ul>
        </div>

        <div style="display: flex; flex-wrap: wrap; gap: 12px; margin-top: clamp(32px, 4vw, 44px)">
            <a href="{{ route('signup') }}" class="od-button od-button--primary">Criar conta e ganhar até @brl(\App\Support\TrialOferta::maximo())</a>
            <a href="{{ $whatsAppUrl ?? config('support.comercial_whatsapp_url') }}" target="_blank" rel="noopener" class="od-button od-button--outline-dark">Falar no WhatsApp</a>
            <a href="{{ route('precos') }}" class="od-button od-button--outline-dark">Ver preços e catálogo</a>
            <a href="{{ route('duvidas') }}" class="od-button od-button--outline-dark">Ler dúvidas frequentes</a>
        </div>

        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px; margin-top: 32px; padding-top: 24px; border-top: 1px solid var(--od-line)">
            <p style="margin: 0; color: var(--od-muted); font-size: 14px; line-height: 1.6">
                Ao entrar em contato, você concorda com nossos
                <a href="{{ route('termos') }}" style="color: var(--od-blue-700); font-weight: 600">Termos de Uso</a>
                e a
                <a href="{{ route('privacidade') }}" style="color: var(--od-blue-700); font-weight: 600">Política de Privacidade</a>.
            </p>
            <a href="{{ route('login') }}" style="color: var(--od-blue-700); font-size: 14px; font-weight: 600">Já tem conta? Entrar</a>
        </div>
    </div>
</section>
