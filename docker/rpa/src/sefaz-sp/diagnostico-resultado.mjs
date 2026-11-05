/** Interpretação só dos metadados sanitizados; nunca presume TTL, refresh ou autonomia. */
export function interpretarDiagnosticoSp(resultado, rede) {
  const respostas = Array.isArray(rede?.respostas) ? rede.respostas : [], pedidos = Array.isArray(rede?.pedidos) ? rede.pedidos : [];
  const sinais = pedidos.filter(p => p.autenticacao).map(p => ({ host: p.host, rota: p.rota,
    pedido_login: p.autenticacao.prompt === 'login', pedido_silencioso: p.autenticacao.prompt === 'none',
    max_age: p.autenticacao.max_age ?? null, wfresh: p.autenticacao.wfresh ?? null,
    offline_access_solicitado: (p.autenticacao.escopos ?? []).includes('offline_access') }));
  const terminalLogin = resultado?.login === true || resultado?.estado === 'AGUARDANDO_HUMANO';
  const autenticado = resultado?.http_entrada === 200 && resultado?.emissor === true && resultado?.autenticado === true
    && resultado?.formulario === true && resultado?.login === false && !resultado?.erro500 && !resultado?.erroSso && !resultado?.erroBlazor && !resultado?.erroSessao;
  return {
    estado: autenticado ? 'FORMULARIO_REQUER_VALIDACAO_INTERATIVA' : terminalLogin ? 'LOGIN_REQUER_AUTENTICACAO_OFICIAL' : 'RESULTADO_INDETERMINADO',
    cadeia: respostas.map(r => ({ host: r.host, rota: r.rota, http: r.http })), sinais_autenticacao: sinais,
    http200_de_login_nao_autentica: terminalLogin, autenticacao_recuperada: autenticado,
    camadas_com_cookie_enviado: [...new Set((rede?.cookies_enviados ?? []).filter(p => (p.cookies ?? []).some(c => c.enviado)).map(p => p.host))],
    sessao_obrigatoria: 'SIDEB precisa aceitar credencial no servidor; SSO estadual/gov.br são usados se a entrada redirecionar. Cookie local não comprova validade.',
    refresh_concedido: 'NAO_DETERMINADO_POR_ESCOPO_OU_DISCOVERY', ttl: 'NAO_MEDIDO', autonomia_comprovada: false,
    proximo_experimento: terminalLogin ? 'POST nativo de certificado e-CNPJ no cliente SIDEB, uma vez, com captura cifrada e parada em 2FA/consentimento/recusa'
      : autenticado ? 'Conferir inicialização interativa, expiração e recuperação sem emissão de manutenção' : 'Diagnosticar transporte/guarda antes de outra autenticação',
    necessidade_humana_demonstrada: false, emissao: false,
  };
}
