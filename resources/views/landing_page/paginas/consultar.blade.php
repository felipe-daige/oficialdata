{{-- Prévia pública de quem digitou um CPF ou uma matrícula (ConsultaPretendidaController). Mostra
     o que existe e quanto custa, nunca dado do titular: nenhuma origem é chamada aqui. O CPF
     aparece mascarado e vem da sessão — a URL desta página não carrega o que foi digitado. --}}
@php($modo = $modo ?? 'cpf')
@if(request()->ajax() && ($seo ?? null))
    <span hidden data-spa-meta
          data-titulo="{{ $seo['title'] ?? '' }}"
          data-canonical="{{ $seo['canonical'] ?? '' }}"></span>
@endif

@if($modo === 'matricula')
<section style="background:#0b1f3a;color:#fff;">
    <div style="max-width:72rem;margin:0 auto;padding:2.5rem 1rem;">
        <p style="font-size:0.875rem;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:#facc15;">
            Registro de imóveis
        </p>

        <h1 style="margin-top:.65rem;font-size:clamp(1.6rem,4vw,2.4rem);font-weight:700;line-height:1.15;color:#fff;">
            Consultar a matrícula {{ $matricula }}
        </h1>

        <p style="margin-top:1rem;max-width:44rem;font-size:1rem;color:rgba(255,255,255,.78);">
            Veja o conteúdo da matrícula (proprietário, ônus, penhoras e cadeia de atos) ou peça a
            certidão de inteiro teor, com fé pública. Você informa o estado, a cidade e o cartório, e o
            emolumento daquele cartório aparece antes de confirmar.
        </p>

        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.75rem 1.25rem;margin-top:1.5rem;">
            <a href="{{ route('signup') }}?origem=consultar-matricula" class="btn-cta">Criar conta e consultar esta matrícula</a>
            <a href="{{ route('login') }}" style="font-size:.95rem;font-weight:600;color:#fff;text-decoration:underline;">Já tenho conta</a>
        </div>

        <p style="margin-top:1rem;font-size:0.875rem;color:rgba(255,255,255,.62);">
            Conta grátis, sem cartão. A primeira consulta você paga no Pix, só o valor dela, sem depósito
            mínimo. Depois do cadastro, a matrícula já aparece preenchida.
        </p>
    </div>
</section>

<section class="od-home-catalog od-consultar-matricula" style="padding-block:2rem 3rem;border-top:0;">
  <div style="max-width:72rem;margin:0 auto;padding-inline:1rem;">
    <h2 style="font-size:1.35rem;font-weight:700;">Duas formas de ler a matrícula</h2>
    <p style="margin:.35rem 0 1.25rem;font-size:1rem;opacity:.8;">Preço a partir do menor emolumento; o valor exato depende do cartório.</p>

    @include('landing_page.partials.catalogo-vitrine', [
        'id' => 'catalogo-matricula',
        'fontes' => $fontesMatricula,
        'totalPj' => count($fontesMatricula),
        'totalPf' => count($fontesMatricula),
    ])
  </div>
</section>
{{-- Duas fontes não pedem busca nem filtro por documento (a matrícula não é CPF nem CNPJ). --}}
<style>.od-consultar-matricula .od-cat-tools { display: none; }</style>
@else
<section style="background:#0b1f3a;color:#fff;">
    <div style="max-width:72rem;margin:0 auto;padding:2.5rem 1rem;">
        <p style="font-size:0.875rem;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:#facc15;">
            Consultas por CPF
        </p>

        <h1 style="margin-top:.65rem;font-size:clamp(1.6rem,4vw,2.4rem);font-weight:700;line-height:1.15;color:#fff;">
            {{ $totalPf }} fontes oficiais aceitam o CPF {{ $documentoMascarado }}
        </h1>

        <p style="margin-top:1rem;max-width:44rem;font-size:1rem;color:rgba(255,255,255,.78);">
            Certidões, processos, protestos, bens e cadastros. Você escolhe as fontes e vê o total antes
            de confirmar.@if($menorPreco) Consultas a partir de R$ {{ number_format($menorPreco, 2, ',', '.') }}.@endif
        </p>

        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.75rem 1.25rem;margin-top:1.5rem;">
            <a href="{{ route('signup') }}?origem=consultar-cpf" class="btn-cta">Criar conta e consultar este CPF</a>
            <a href="{{ route('login') }}" style="font-size:.95rem;font-weight:600;color:#fff;text-decoration:underline;">Já tenho conta</a>
        </div>

        <p style="margin-top:1rem;font-size:0.875rem;color:rgba(255,255,255,.62);">
            Conta grátis, sem cartão. Depois do cadastro, o CPF já aparece preenchido na consulta.
        </p>
    </div>
</section>

{{-- `.od-home-catalog` dá à vitrine o tratamento de tema escuro e a escala de 16 px da home; sem
     ele o cartão fica branco com título claro no modo escuro. --}}
<section class="od-home-catalog" style="padding-block:2rem 3rem;border-top:0;">
  <div style="max-width:72rem;margin:0 auto;padding-inline:1rem;">
    <h2 style="font-size:1.35rem;font-weight:700;">O que dá para consultar</h2>
    <p style="margin:.35rem 0 1.25rem;font-size:1rem;opacity:.8;">Preço por consulta. Toque numa fonte para começar.</p>

    @include('landing_page.partials.catalogo-vitrine', [
        'id' => 'catalogo-cpf',
        'fontes' => $catalogoFontes,
        'totalPj' => $totalPj,
        'totalPf' => $totalPf,
        'limite' => 12,
        'limiteEstreito' => 6,
    ])
  </div>
</section>
@endif
