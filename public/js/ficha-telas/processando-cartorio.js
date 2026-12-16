/* Processando dos documentos do cartório: o pedido anda de Você até a Ficha, e cada parada ganha o carimbo quando acontece.
 * Os horários são os do pedido; a régua do dia só aparece quando o documento tem prazo em horas úteis (inteiro teor). */
(function () {
    'use strict';
    var F = window.FichaTela, ABRE = 9, FECHA = 17;

    // Data e hora em São Paulo, seja qual for o fuso do aparelho.
    function sp(quando) {
        var p = {};
        new Intl.DateTimeFormat('en-US', { timeZone: 'America/Sao_Paulo', weekday: 'short', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
            .formatToParts(quando).forEach(function (x) { p[x.type] = x.value; });
        return { dia: p.day + '/' + p.month, semana: p.weekday, min: Number(p.hour) * 60 + Number(p.minute) };
    }
    var util = function (s) { return s.semana !== 'Sat' && s.semana !== 'Sun'; };

    // Anda no relógio só no horário em que o cartório atende. Feriado não entra na conta, por isso a tela diz "costuma".
    function somarUteis(inicio, horas) {
        var t = new Date(inicio).getTime(), falta = horas * 60;
        for (var i = 0; i < 14 * 24 * 60 && falta > 0; i += 5) {
            t += 5 * 60000;
            var s = sp(t);
            if (util(s) && s.min > ABRE * 60 && s.min <= FECHA * 60) falta -= 5;
        }
        return t;
    }

    F.definir('processando-cartorio', class extends F.Processando {
        constructor(dados, pagina) { super(dados, pagina); this.passo = 900; this.passosDaChegada = 3; this.relogio = Date.now() - new Date(dados.agora).getTime(); }
        valores() {
            var d = this.dados, c = d.cartorio || {}, agora = Date.now() - this.relogio, chegou = Boolean(d.final), pronta = this.acabou();
            var parada = chegou ? 3 : c.aceito_em ? 2 : c.pedido_em ? 1 : 0;
            var hoje = sp(agora), limite = d.horas ? somarUteis(c.aceito_em || d.inicio, d.horas) : null, fim = limite && sp(limite), noDia = fim && fim.dia === hoje.dia;
            var comeco = sp(new Date(c.aceito_em || d.inicio).getTime());
            // A régua vai das 8h às 18h; começo e prazo fora do dia de hoje encostam na borda.
            var casa = function (min) { return Math.max(0, Math.min(100, (min - 480) / 600 * 100)); };
            var de = comeco.dia === hoje.dia ? Math.max(casa(comeco.min), 10) : 10, ate = Math.min(casa(hoje.min), 90), passou = limite && agora > limite;
            var titulos = ['Pagamento recebido', 'A central dos cartórios recebeu', 'O cartório está emitindo', pronta ? 'O documento chegou' : 'Chegou. Guardando no seu pedido'];
            var carimbo = function (palavra, quando) { return palavra + (quando ? ' ' + F.hora(quando) : ''); };
            var nomes = [['Você', 'Pediu e pagou', carimbo('PAGO', d.inicio)], ['Central dos cartórios', 'Encaminha o pedido', carimbo('ENVIADO', c.aceito_em)], [d.emissor, 'Emite e assina', 'EMITIDO'], ['Ficha do Imóvel', 'Confere e guarda', 'PRONTO']];
            return {
                titulo: titulos[parada], classeTitulo: '', sub: [d.ficha, d.titulo !== d.ficha ? d.titulo : null, d.onde].filter(Boolean).join(' · '), hora: F.hora(agora),
                posicao: [12.5, 37.5, 62.5, 87.5][parada] + '%', andado: [0, 25, 50, 75][parada] + '%',
                luz: parada === 2 ? '#E2EC6E' : '#2F6148', classeJanela: parada === 2 ? 'janela' : '', lacre: parada === 3 ? '#16A34A' : '#C9D6CE',
                paradas: nomes.map(function (n, i) { return { nome: n[0], texto: n[1], carimbo: n[2], tinta: i <= parada ? '#FAFDFA' : '#B8C9BD', carimbado: i === 0 || (i === 1 ? parada >= 2 : i === 2 ? parada === 3 : pronta) }; }),
                dia: Boolean(limite) && !chegou && util(hoje), comecou: de + '%', decorrido: Math.max(0, ate - de) + '%',
                limite: (noDia ? casa(fim.min) : 100) + '%', limiteTexto: (noDia ? Math.min(casa(fim.min) + 1.2, 76) : 70) + '%',
                rotuloLimite: noDia ? 'prazo de ' + d.horas + ' horas úteis' : 'o prazo passa para ' + (fim ? fim.dia : ''),
                previsao: !limite ? '' : passou ? 'O cartório passou do prazo. Estamos acompanhando' : 'Costuma sair ' + (noDia ? 'hoje' : 'em ' + fim.dia) + ' até ' + F.hora(limite),
                conferencia: pronta ? 'Ele fica guardado neste mesmo endereço, em Pedidos.'
                    : (d.horas ? 'O prazo só conta no horário em que o cartório atende. ' : (d.prazo ? d.prazo + ' ' : '')) + 'Pode fechar a página: avisamos por e-mail.',
                pronta: pronta, esperando: !pronta && Boolean(d.adiantar), adiantar: d.adiantar || '#', abrir: this.abrir()
            };
        }
    });
})();
