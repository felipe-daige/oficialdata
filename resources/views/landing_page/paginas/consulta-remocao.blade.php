@php
    $cnpjFormatado = \App\Support\Cnpj::formatar($cnpj);
    $campo = 'width:100%;border:1px solid var(--ui-border);border-radius:8px;padding:.65rem .8rem;font-size:1rem;color:var(--ui-text);background:var(--ui-surface);';
    $rotulo = 'display:block;font-size:.875rem;font-weight:700;color:var(--ui-text-soft);margin-bottom:.35rem;';
    $erroCss = 'margin-top:.3rem;font-size:.875rem;color:var(--ui-tint-red-text);';
@endphp

@if(request()->ajax() && ($seo ?? null))
    <span hidden data-spa-meta
          data-titulo="{{ $seo['title'] ?? '' }}"
          data-canonical="{{ $seo['canonical'] ?? '' }}"></span>
@endif

<section style="background:#0b1f3a;color:#fff;">
    <div style="max-width:44rem;margin:0 auto;padding:2.5rem 1rem;">
        <a href="{{ route('consulta.show', ['cnpj' => $cnpj]) }}" style="font-size:.875rem;color:rgba(255,255,255,.72);">← Voltar ao CNPJ {{ $cnpjFormatado }}</a>
        <h1 style="margin-top:1rem;font-size:1.75rem;font-weight:700;line-height:1.2;">Pedido de remoção de dados de sócio</h1>
        <p style="margin-top:.75rem;color:rgba(255,255,255,.8);">
            A página deste CNPJ mostra o quadro societário que a Receita Federal publica como dado aberto.
            Se o seu nome aparece como sócio e você não quer que ele seja exibido aqui, faça o pedido abaixo.
            O nome sai na hora das páginas públicas desta plataforma (este CNPJ e as filiais). O dado continua
            público na Receita Federal.
        </p>
    </div>
</section>

<section style="background:var(--ui-surface-muted);">
    <div style="max-width:44rem;margin:0 auto;padding:2rem 1rem;">
        @if(session('remocao_enviada'))
            <div role="status" style="border:1px solid #a7f3d0;border-left:4px solid #047857;border-radius:10px;background:var(--ui-surface);padding:1rem 1.25rem;margin-bottom:1.5rem;">
                <p style="font-weight:700;color:var(--ui-tint-green-text);">Pronto, o nome saiu da página.</p>
                <p style="margin-top:.35rem;font-size:.9375rem;color:var(--ui-text-soft);">
                    O nome não aparece mais na página pública deste CNPJ nem nas das filiais, inclusive nos arquivos
                    para baixar. Buscadores como o Google podem levar alguns dias para atualizar a cópia deles.
                </p>
            </div>
        @endif

        @if(empty($socios))
            <div style="border:1px solid #e5e7eb;border-radius:12px;background:var(--ui-surface);padding:1.5rem;">
                <p style="color:var(--ui-text-soft);">Este CNPJ não tem sócio pessoa física exibido na página, então não há nome a remover.</p>
            </div>
        @else
            <form method="POST" action="{{ route('consulta.remocao.enviar', ['cnpj' => $cnpj]) }}"
                  style="border:1px solid #e5e7eb;border-radius:12px;background:var(--ui-surface);padding:1.5rem;display:grid;gap:1.1rem;">
                @csrf

                <div>
                    <label for="socio" style="{{ $rotulo }}">Qual nome deve sair da página?</label>
                    <select id="socio" name="socio" required style="{{ $campo }}">
                        <option value="">Escolha o sócio</option>
                        @foreach($socios as $nome)
                            <option value="{{ $nome }}" @selected(old('socio') === $nome)>{{ $nome }}</option>
                        @endforeach
                    </select>
                    @error('socio')<p style="{{ $erroCss }}">{{ $message }}</p>@enderror
                </div>

                <div>
                    <span style="{{ $rotulo }}">Quem está pedindo?</span>
                    <label style="display:flex;gap:.5rem;align-items:center;font-size:.9375rem;color:var(--ui-text-soft);">
                        <input type="radio" name="relacao" value="titular" @checked(old('relacao', 'titular') === 'titular')> Sou a pessoa listada
                    </label>
                    <label style="display:flex;gap:.5rem;align-items:center;font-size:.9375rem;color:var(--ui-text-soft);margin-top:.35rem;">
                        <input type="radio" name="relacao" value="representante" @checked(old('relacao') === 'representante')> Represento a pessoa listada
                    </label>
                    @error('relacao')<p style="{{ $erroCss }}">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="solicitante_nome" style="{{ $rotulo }}">Seu nome completo</label>
                    <input id="solicitante_nome" name="solicitante_nome" type="text" required maxlength="200"
                           value="{{ old('solicitante_nome') }}" autocomplete="name" style="{{ $campo }}">
                    @error('solicitante_nome')<p style="{{ $erroCss }}">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="solicitante_email" style="{{ $rotulo }}">E-mail para a resposta</label>
                    <input id="solicitante_email" name="solicitante_email" type="email" required maxlength="200"
                           value="{{ old('solicitante_email') }}" autocomplete="email" style="{{ $campo }}">
                    @error('solicitante_email')<p style="{{ $erroCss }}">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="mensagem" style="{{ $rotulo }}">Algo que devamos saber? <span style="font-weight:400;color:var(--ui-text-muted);">(opcional)</span></label>
                    <textarea id="mensagem" name="mensagem" rows="3" maxlength="2000" style="{{ $campo }}">{{ old('mensagem') }}</textarea>
                    @error('mensagem')<p style="{{ $erroCss }}">{{ $message }}</p>@enderror
                </div>

                <label style="display:flex;gap:.6rem;align-items:flex-start;font-size:.9375rem;color:var(--ui-text-soft);">
                    <input type="checkbox" name="declaracao" value="1" required style="margin-top:.25rem;" @checked(old('declaracao'))>
                    <span>Declaro que sou a pessoa listada ou que tenho autorização dela para fazer este pedido.</span>
                </label>
                @error('declaracao')<p style="{{ $erroCss }}">{{ $message }}</p>@enderror

                <button type="submit"
                        style="justify-self:start;border:1px solid #1e4fa0;border-radius:8px;background:#1e4fa0;padding:.7rem 1.3rem;font-size:.9375rem;font-weight:700;color:#fff;cursor:pointer;">
                    Remover meu nome
                </button>

                <p style="font-size:.875rem;color:var(--ui-text-muted);">
                    Usamos o seu nome e e-mail só para registrar este pedido e falar com você sobre ele. Detalhes na
                    <a href="{{ route('privacidade') }}" style="color:var(--ui-action);text-decoration:underline;">política de privacidade</a>.
                </p>
            </form>
        @endif
    </div>
</section>
