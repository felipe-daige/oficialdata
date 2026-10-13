/** Depois do login humano via VNC: node src/tjsp-eproc/extrair-cookies.mjs PORTA [tjsp|tjsc|tjms]. */
// Passa pela rota para compartilhar a trava de importação/manutenção do servidor.
const porta = Number(process.argv[2]);
const tribunal = process.argv[3] ?? 'tjsp';
if (!Number.isInteger(porta) || porta < 1024 || porta > 65535 || !['tjsp', 'tjsc', 'tjms'].includes(tribunal)) {
  console.error('uso: node src/tjsp-eproc/extrair-cookies.mjs PORTA_CDP [tjsp|tjsc|tjms]');
  process.exit(1);
}
if (!process.env.RPA_TOKEN) {
  console.error('RPA_TOKEN ausente');
  process.exit(1);
}
try {
  const resposta = await fetch(`http://127.0.0.1:${process.env.RPA_PORTA ?? 3000}/tjsp-eproc/sessao/importar`, {
    method: 'POST', headers: { authorization: `Bearer ${process.env.RPA_TOKEN}`, 'content-type': 'application/json' },
    body: JSON.stringify({ tribunal, porta }), signal: AbortSignal.timeout(45000),
  });
  const resultado = await resposta.json();
  // Lista fechada de metadados; nenhum cookie em stdout ou arquivo intermediário.
  console.log(JSON.stringify({ estado: resultado.estado, codigo: resultado.codigo, tribunal, expiraEm: resultado.sessao?.expiraEm }));
  process.exitCode = resposta.ok && resultado.estado === 'SUCESSO' ? 0 : 1;
} catch {
  console.error('falha ao importar; confira o serviço RPA e a porta CDP local');
  process.exitCode = 1;
}
