@if ($pessoa->is_admin)
    <span class="a-admin-selo a-admin-selo--compacto" style="background-color: #E2F1FA; color: #234757">Admin</span>
@endif
@if ($pessoa->bloqueado_em)
    <span class="a-admin-selo" style="background-color: #FBE3E0; color: #79231D">Acesso bloqueado</span>
@endif
