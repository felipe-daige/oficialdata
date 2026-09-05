@props([
    'user' => null,
    'tamanho' => 'md',
])

{{-- Avatar do usuário: iniciais brancas sobre o azul de ação, MESMO desenho no perfil, na sidebar
     e na topbar. Iniciais e cor vêm de `App\Support\AvatarUsuario` (fonte única) — não repetir a
     regra de fallback na view. Cor por `style` inline: `bg-*` do Tailwind v4 compila `oklch()` e
     não renderiza em todo browser (docs/plataforma/design-system/README.md). --}}
<span {{ $attributes->merge(['class' => 'avatar-usuario avatar-usuario--'.$tamanho]) }}
      style="background-color: {{ \App\Support\AvatarUsuario::COR }}"
      aria-hidden="true">{{ \App\Support\AvatarUsuario::iniciais($user) }}</span>
