{{--
    Seis caixas de um dígito para o código do WhatsApp. Comportamento em public/js/verificacao-contato.js
    (`VerificacaoContato.caixasCodigo`). `name` opcional: quando vem, um hidden leva SÓ os dígitos
    no envio do formulário. docs/plataforma/verificacao-celular.md
--}}
@php($otpId = $id ?? 'otp')
@once
    <style>
        .otp { display: flex; gap: 8px; justify-content: center; }
        .otp__caixa {
            width: 46px; height: 56px; padding: 0; text-align: center;
            font-size: 24px; font-weight: 600; font-variant-numeric: tabular-nums;
            color: var(--ui-text, #0f1b2d); background: var(--ui-surface, #fff);
            border: 1.5px solid var(--ui-border-strong, #b8c2cf); border-radius: 8px;
            caret-color: var(--ui-action, #1e4679);
            transition: border-color .15s, box-shadow .15s;
        }
        .otp__caixa:focus { outline: none; border-color: var(--ui-action, #1e4679); box-shadow: 0 0 0 3px var(--ui-tint-action-bg, rgba(30,70,121,.15)); }
        .otp__caixa:disabled { opacity: .5; }
        .otp--erro .otp__caixa { border-color: var(--ui-tint-red-text, #b91c1c); }
        @media (prefers-reduced-motion: no-preference) {
            .otp--erro { animation: otp-tremer .3s; }
            @keyframes otp-tremer { 25% { transform: translateX(-5px); } 75% { transform: translateX(5px); } }
        }
        .vc-reenviar:disabled { opacity: .6; text-decoration: none; cursor: default; }
        @media (max-width: 380px) { .otp { gap: 6px; } .otp__caixa { width: 40px; height: 52px; font-size: 22px; } }
    </style>
@endonce
<div class="otp" id="{{ $otpId }}" data-otp role="group" aria-label="Código de 6 dígitos">
    @for ($i = 0; $i < 6; $i++)
        <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1"
               @if($i === 0) autocomplete="one-time-code" @else autocomplete="off" @endif
               class="otp__caixa" data-otp-caixa aria-label="Dígito {{ $i + 1 }}">
    @endfor
</div>
@isset($name)
    <input type="hidden" name="{{ $name }}" data-otp-valor>
@endisset
