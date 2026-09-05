import { createInterface } from 'node:readline/promises';
import { stdin, stdout } from 'node:process';

import { TelegramClient } from 'telegram';
import { StringSession } from 'telegram/sessions/index.js';

import { gravarSessao, lerSessao } from './cliente.js';
import { config } from './config.js';

/**
 * Login interativo — roda UMA vez, à mão, e grava a StringSession no volume.
 *
 * Precisa ser humano e precisa ser raro: o código chega por SMS/app do Telegram, e conta que pede
 * código repetidamente é conta que o Telegram passa a tratar como comprometida. Depois desta vez,
 * o servidor só CONECTA com a sessão gravada e nunca mais pede código.
 *
 *   docker exec -it oficialdata-telegram-1 node src/login.js
 */
const rl = createInterface({ input: stdin, output: stdout });

const perguntar = async (texto) => (await rl.question(texto)).trim();

if (config.apiId === 0 || config.apiHash === '') {
  console.error('TELEGRAM_API_ID / TELEGRAM_API_HASH vazios. Pegue o par em https://my.telegram.org → API development tools.');
  process.exit(1);
}

if (lerSessao() !== '') {
  const r = await perguntar('Já existe sessão gravada. Sobrescrever? (s/N) ');
  if (r.toLowerCase() !== 's') {
    console.log('Nada feito.');
    process.exit(0);
  }
}

const cliente = new TelegramClient(new StringSession(''), config.apiId, config.apiHash, {
  connectionRetries: 5,
});

await cliente.start({
  phoneNumber: async () => config.telefone || perguntar('Telefone (com +55): '),
  phoneCode: async () => perguntar('Código que o Telegram enviou: '),
  password: async () => config.senha2fa || perguntar('Senha de verificação em duas etapas: '),
  onError: (e) => console.error('erro no login:', e.message),
});

gravarSessao(cliente.session.save());

const eu = await cliente.getMe();
console.log(`\nSessão gravada em ${config.sessaoArquivo} (0600).`);
console.log(`Logado como: ${[eu.firstName, eu.lastName].filter(Boolean).join(' ')} @${eu.username ?? '—'} (id ${eu.id}).`);
console.log('\nEste arquivo entra na conta sem senha e sem código. Tratar como credencial.');

await cliente.disconnect();
rl.close();
process.exit(0);
