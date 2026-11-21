// Simulador anual de regimes tributários. Premissas e limites: docs/produtos/calculos/README.md.
(function () {
"use strict";

const BRL=new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL',minimumFractionDigits:2,maximumFractionDigits:2});
const fm=v=>BRL.format(v);
const pc=v=>(v*100).toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2})+'%';
const parse = valor => {
  let s = String(valor).trim().replace(/\s/g, '');
  if (!/^-?(?:\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?|\d+(?:[.,]\d{1,2})?)$/.test(s)) return NaN;
  if (s.includes(',')) s = s.replace(/\./g, '').replace(',', '.');
  else if (/\.\d{3}$/.test(s)) s = s.replace(/\./g, '');
  return Number(s);
};

const ATIV={
  comercio:{nome:'Comércio',pIR:.08,pCS:.12,anexo:'I',loc:'ICMS',aliq:18},
  industria:{nome:'Indústria',pIR:.08,pCS:.12,anexo:'II',loc:'ICMS',aliq:18},
  servFR:{nome:'Serviços com Fator R (TI, consultoria, engenharia, medicina, odontologia…)',pIR:.32,pCS:.32,anexo:'FR',loc:'ISS',aliq:5},
  servIII:{nome:'Serviços do Anexo III (contabilidade, manutenção, agência de viagem…)',pIR:.32,pCS:.32,anexo:'III',loc:'ISS',aliq:5},
  servIV:{nome:'Serviços do Anexo IV (advocacia, construção civil, limpeza, vigilância)',pIR:.32,pCS:.32,anexo:'IV',loc:'ISS',aliq:5},
  hosp:{nome:'Serviços hospitalares ou transporte de cargas',pIR:.08,pCS:.12,anexo:'III',loc:'ISS',aliq:5}
};
// [limite, alíquota nominal, parcela a deduzir], partilha: parcela PIS+Cofins e ICMS/ISS por faixa
const SN={
 I:{f:[[180e3,.04,0],[360e3,.073,5940],[720e3,.095,13860],[1.8e6,.107,22500],[3.6e6,.143,87300],[4.8e6,.19,378000]],pc:[.155,.155,.155,.155,.155,.344],lc:[.34,.34,.335,.335,.335,0]},
 II:{f:[[180e3,.045,0],[360e3,.078,5940],[720e3,.10,13860],[1.8e6,.112,22500],[3.6e6,.147,85500],[4.8e6,.30,720000]],pc:[.14,.14,.14,.14,.14,.255],lc:[.32,.32,.32,.32,.32,0]},
 III:{f:[[180e3,.06,0],[360e3,.112,9360],[720e3,.135,17640],[1.8e6,.16,35640],[3.6e6,.21,125640],[4.8e6,.33,648000]],pc:[.156,.171,.166,.166,.156,.195],lc:[.335,.32,.325,.325,.335,0]},
 IV:{f:[[180e3,.045,0],[360e3,.09,8100],[720e3,.102,12420],[1.8e6,.14,39780],[3.6e6,.22,183780],[4.8e6,.33,828000]],pc:[.215,.25,.24,.23,.22,.25],lc:[.445,.40,.40,.40,.40,0]},
 V:{f:[[180e3,.155,0],[360e3,.18,4500],[720e3,.195,9900],[1.8e6,.205,17100],[3.6e6,.23,62100],[4.8e6,.305,540000]],pc:[.1715,.1715,.1815,.1915,.1715,.20],lc:[.14,.17,.19,.21,.235,0]}
};
const COLORS={irpj:'--c-irpj',csll:'--c-csll',pis:'--c-pis',cbs:'--c-cbs',ibs:'--c-ibs',loc:'--c-loc',folha:'--c-folha',das:'--c-das'};

function phase(y){ // f = fração do ICMS/ISS já convertida em IBS
  const F={2026:0,2027:0,2028:0,2029:.1,2030:.2,2031:.3,2032:.4,2033:1};return F[y];
}

function calc(dados){
  const R=dados.fat,L=dados.luc,W=dados.folha,C=dados.comp;
  const a=ATIV[dados.ativ],y=+dados.ano,f=phase(y);
  const aliq=dados.aloc/100,cbsRef=dados.cbs/100,ibsRef=dados.ibs/100;
  const enc=dados.enc/100,cpp4=dados.cpp4/100;
  const flags={};['fSocioPJ','fExt','fGrupo','fDeb','fVed','fFin','fLExt','fBen'].forEach(k=>flags[k]=Boolean(dados[k]));
  const isICMS=a.loc==='ICMS';
  const cbsR=y<2027?0:(y<=2028?Math.max(0,cbsRef-.001):cbsRef);
  const ibsR=y<2027?0:(y<=2028?.001:(y>=2033?ibsRef:ibsRef*f));
  const locFactor=1-f;

  // ICMS/ISS próprio (regime normal)
  const locGross=aliq*R*locFactor;
  const locNet=(isICMS?Math.max(0,aliq*(R-C)):aliq*R)*locFactor;
  // base da CBS/IBS: exclui ICMS/ISS
  const ivaNet=Math.max(0,R*(1-aliq*locFactor)-(isICMS?C*(1-aliq*locFactor):C));
  const ivaNetSimples=Math.max(0,R-C);

  const out=[];
  // ---------- LUCRO REAL ----------
  {
    const items=[];
    const Lp=Math.max(0,L);
    items.push(['irpj','IRPJ (15% + adicional 10%)',.15*Lp+.10*Math.max(0,Lp-240000)]);
    items.push(['csll','CSLL (9%)',.09*Lp]);
    if(y<2027){
      const base=R-(isICMS?aliq*R:0),cred=isICMS?C*(1-aliq):C;
      items.push(['pis','PIS/Cofins não cumulativos (9,25% com créditos)',.0925*Math.max(0,base-cred)]);
    }else{
      items.push(['cbs','CBS ('+pc(cbsR)+', com créditos)',cbsR*ivaNet]);
      items.push(['ibs','IBS ('+pc(ibsR)+', com créditos)',ibsR*ivaNet]);
    }
    if(locFactor>0)items.push(['loc',a.loc+(locFactor<1?' ('+Math.round(locFactor*100)+'% da alíquota)':'')+(isICMS?' líquido de créditos':''),locNet]);
    items.push(['folha','Encargos sobre a folha ('+pc(enc)+')',W*enc]);
    const why=[],notes=[];let status='ok';
    const must=[];
    if(R>78e6)must.push('receita acima de R$ 78 milhões');
    if(flags.fFin)must.push('atividade financeira, seguros, factoring ou securitização');
    if(flags.fLExt)must.push('lucros ou rendimentos do exterior');
    if(flags.fBen)must.push('benefício fiscal de isenção ou redução do IRPJ');
    if(must.length){status='must';notes.push('Obrigatório: '+must.join('; ')+'.')}
    if(L<=0)notes.push('Com prejuízo, não há IRPJ nem CSLL; o prejuízo pode compensar até 30% do lucro de anos seguintes.');
    notes.push('Apuração trimestral ou anual com estimativas mensais; exige escrituração completa (LALUR/LACS).');
    out.push({id:'real',nome:'Lucro real',items,status,why,notes,elig:true});
  }
  // ---------- LUCRO PRESUMIDO ----------
  {
    const items=[],why=[],notes=[];
    const ex=Math.max(0,R-5e6),bas=Math.min(R,5e6);
    const bIR=a.pIR*bas+a.pIR*1.1*ex, bCS=a.pCS*R+a.pCS*.1*ex*(y===2026?.75:1);
    items.push(['irpj','IRPJ (15% + adicional) sobre presunção de '+pc(a.pIR).replace(',00',''),.15*bIR+.10*Math.max(0,bIR-240000)]);
    items.push(['csll','CSLL (9%) sobre presunção de '+pc(a.pCS).replace(',00',''),.09*bCS]);
    if(y<2027){
      const base=R-(isICMS?aliq*R:0);
      items.push(['pis','PIS/Cofins cumulativos (3,65%, sem créditos)',.0365*base]);
    }else{
      items.push(['cbs','CBS ('+pc(cbsR)+', com créditos)',cbsR*ivaNet]);
      items.push(['ibs','IBS ('+pc(ibsR)+', com créditos)',ibsR*ivaNet]);
    }
    if(locFactor>0)items.push(['loc',a.loc+(locFactor<1?' ('+Math.round(locFactor*100)+'% da alíquota)':'')+(isICMS?' líquido de créditos':''),locNet]);
    items.push(['folha','Encargos sobre a folha ('+pc(enc)+')',W*enc]);
    let elig=true;
    if(R>78e6){elig=false;why.push('Receita acima de R$ 78 milhões.')}
    if(flags.fFin){elig=false;why.push('Atividade financeira, seguros, factoring ou securitização obriga ao lucro real.')}
    if(flags.fLExt){elig=false;why.push('Lucros ou rendimentos do exterior obrigam ao lucro real.')}
    if(flags.fBen){elig=false;why.push('Benefício de isenção ou redução do IRPJ obriga ao lucro real.')}
    if(ex>0)notes.push('LC 224/2025: presunção 10% maior sobre '+fm(ex)+' (parcela acima de R$ 5 milhões). Distribuição uniforme da receita entre os trimestres; decisões individuais não modeladas.');
    if(y===2026&&ex>0)notes.push('CSLL: acréscimo somente de abril a dezembro (receita uniforme nos quatro trimestres).');
    if(y>=2027)notes.push('A partir de 2027 o presumido deixa o PIS/Cofins cumulativo e passa à CBS não cumulativa, com créditos.');
    if(L>0&&L/R<a.pIR)notes.push('Sua margem ('+pc(L/R)+') é menor que a presumida ('+pc(a.pIR)+'): o lucro real tende a tributar menos o lucro.');
    out.push({id:'pres',nome:'Lucro presumido',items,status:elig?'ok':'no',why,notes,elig});
  }
  // ---------- SIMPLES ----------
  const fatorR=R>0?W/R:0;
  let anexo=a.anexo;
  if(anexo==='FR')anexo=fatorR>=.28?'III':'V';
  const snWhy=[];
  if(R>4.8e6)snWhy.push('Receita acima de R$ 4,8 milhões.');
  if(flags.fSocioPJ)snWhy.push('Sócio pessoa jurídica ou sociedade anônima.');
  if(flags.fExt)snWhy.push('Sócio domiciliado no exterior.');
  if(flags.fGrupo)snWhy.push('Faturamento global dos sócios acima de R$ 4,8 milhões.');
  if(flags.fDeb)snWhy.push('Débito sem exigibilidade suspensa (pode regularizar e optar).');
  if(flags.fVed)snWhy.push('Atividade vedada ao Simples.');
  if(flags.fFin)snWhy.push('Atividade financeira vedada ao Simples.');
  const snElig=snWhy.length===0;
  if(R>0&&R<=4.8e6){
    const T=SN[anexo];let i=T.f.findIndex(r=>R<=r[0]);
    const [,nom,pd]=T.f[i];const ef=(R*nom-pd)/R;const das=R*ef;
    const faixa6=i===5;
    const baseNotes=[];
    baseNotes.push('Anexo '+anexo+', faixa '+(i+1)+', alíquota efetiva '+pc(ef)+'.');
    if(a.anexo==='FR')baseNotes.push('Fator R de '+pc(fatorR)+(fatorR>=.28?' (≥ 28%): Anexo III.':' (< 28%): Anexo V. Com folha de '+fm(.28*R)+' iria para o Anexo III.'));
    if(faixa6)baseNotes.push('Acima do sublimite de R$ 3,6 milhões: '+a.loc+' pago fora do DAS, pelas regras normais.');
    if(R>81000)void 0;else baseNotes.push('Até R$ 81 mil por ano, o MEI pode ser alternativa (valor fixo mensal), se a atividade e a situação dos sócios permitirem.');
    const mk=(hib)=>{
      const items=[];const n=[...baseNotes];
      let dasV=das;
      if(hib){dasV=das*(1-T.pc[i]-T.lc[i]*f)}
      items.push(['das','DAS'+(hib?' sem CBS/IBS':''),dasV]);
      if(anexo==='IV')items.push(['folha','CPP fora do DAS no Anexo IV ('+pc(cpp4)+')',W*cpp4]);
      if(faixa6&&locFactor>0)items.push(['loc',a.loc+' fora do DAS'+(locFactor<1?' ('+Math.round(locFactor*100)+'%)':''),locNet]);
      if(hib){
        items.push(['cbs','CBS por fora ('+pc(cbsR)+', com créditos)',cbsR*ivaNetSimples]);
        items.push(['ibs','IBS por fora ('+pc(ibsR)+', com créditos)',ibsR*ivaNetSimples]);
        n.push('Transfere crédito integral de CBS/IBS a clientes empresas, o que pode compensar o custo maior em vendas B2B.');
      }else{
        if(faixa6&&ibsR>0)items.push(['ibs','IBS fora do DAS ('+pc(ibsR)+')',ibsR*ivaNet]);
        if(y>=2027)n.push('CBS/IBS dentro do DAS: clientes empresas só aproveitam crédito do valor efetivamente pago no DAS.');
        if(anexo!=='IV')n.push('A CPP (INSS patronal) já está dentro do DAS.');
      }
      return {items,notes:n};
    };
    const d=mk(false);
    out.push({id:'sn',nome:y>=2027?'Simples Nacional, CBS/IBS no DAS':'Simples Nacional',items:d.items,status:snElig?'ok':'no',why:snWhy,notes:d.notes,elig:snElig});
    if(y>=2027){const h=mk(true);out.push({id:'snh',nome:'Simples Nacional híbrido (CBS/IBS por fora)',items:h.items,status:snElig?'ok':'no',why:snWhy,notes:h.notes,elig:snElig});}
  }else{
    out.push({id:'sn',nome:'Simples Nacional',items:[],status:'no',why:snWhy.length?snWhy:['Informe o faturamento.'],notes:R>5.76e6?['Acima de R$ 5,76 milhões (limite + 20%), a exclusão é imediata, no mês seguinte.']:[],elig:false,none:true});
  }
  if(flags.fFin)out.forEach(r=>{r.none=true;r.items=[];r.notes.push('Atividade financeira exige regras específicas não cobertas por esta simulação.');});
  out.forEach(r=>r.total=r.items.reduce((s,x)=>s+x[2],0));
  return {R,y,out};
}


window.SimuladorRegimesTributarios = { calcular: calc, parse, atividades: ATIV, tabelas: SN };
window.initSimuladorRegimesTributarios = function () {
    const root = document.getElementById('regimes-tributarios');
    if (!root || root.dataset.initialized) return;
    root.dataset.initialized = 'true';

    const $ = id => root.querySelector('#' + id);
    const find = selector => root.querySelector(selector);
    const all = selector => [...root.querySelectorAll(selector)];
    const form = $('f');
    const next = find('[data-acao="continuar"]');
    const back = find('[data-acao="voltar"]');
    const touched = new Set();
    const initialYear = $('ano').value;
    let step = 1;
    let reached = 1;

    const titles = {
        1: ['Qual é a atividade da empresa?', 'Escolha o perfil que melhor representa a operação. O resultado compara todos os anos de 2026 a 2033.'],
        2: ['Quais são os valores anuais?', 'Use o mesmo período de 12 meses em todos os campos. Se não houver valor, informe zero.'],
        3: ['Alguma condição muda o enquadramento?', 'Confira as situações abaixo. Você também pode ajustar as alíquotas usadas na simulação.'],
        4: ['Quanto a empresa pagaria por ano?', 'Compare os totais de 2026 a 2033 e confira abaixo a composição do ano escolhido.'],
    };
    const activities = {
        comercio: ['Comércio', 'Compra e venda de mercadorias'],
        industria: ['Indústria', 'Fabricação e transformação de produtos'],
        servFR: ['Serviços com Fator R', 'TI, consultoria, engenharia, medicina e odontologia'],
        servIII: ['Serviços do Anexo III', 'Contabilidade, manutenção e agência de viagem'],
        servIV: ['Serviços do Anexo IV', 'Advocacia, construção, limpeza e vigilância'],
        hosp: ['Hospitalares ou transporte de cargas', 'Perfil com presunção de 8% / 12% no modelo'],
    };
    const names = {
        real: 'Lucro real', pres: 'Lucro presumido', sn: 'Simples Nacional', snh: 'Simples híbrido',
    };
    const numericSteps = {fat: 2, luc: 2, folha: 2, comp: 2, aloc: 3, cbs: 3, ibs: 3, enc: 3, cpp4: 3};
    const flags = ['fSocioPJ', 'fExt', 'fGrupo', 'fDeb', 'fVed', 'fFin', 'fLExt', 'fBen'];
    const esc = value => String(value).replace(/[&<>"']/g, char => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[char]));

    $('rt-atividades').innerHTML = Object.entries(activities).map(([key, [title, note]]) =>
        `<label class="rt-option"><input type="radio" name="atividade" value="${key}"><span><strong>${title}</strong><span class="rt-option-note">${note}</span></span></label>`
    ).join('');

    function numberState(id) {
        const value = parse($(id).value);
        const percentage = numericSteps[id] === 3;
        const valid = Number.isFinite(value) && Math.abs(value) <= 1e12 &&
            (id === 'luc' || value >= 0) && (id !== 'fat' || value > 0) && (!percentage || value <= 100);
        let message = 'Informe um número válido.';
        if (id === 'fat') message = 'Informe um faturamento maior que zero.';
        else if (percentage) message = 'Informe um percentual entre 0 e 100.';
        else if (id !== 'luc') message = 'Informe um valor igual ou maior que zero.';
        return {value, valid, message};
    }

    function validateField(id, reveal = false) {
        const state = numberState(id);
        const show = reveal || touched.has(id);
        const error = $(id + '-erro');
        $(id).setAttribute('aria-invalid', String(show && !state.valid));
        $(id).setCustomValidity(state.valid ? '' : state.message);
        error.textContent = state.message;
        error.hidden = state.valid || !show;
        return state.valid;
    }

    function validStep(target, reveal = false) {
        if (target === 1) {
            const valid = Boolean(ATIV[$('ativ').value]);
            $('rt-atividade-erro').hidden = valid || !reveal;
            return valid;
        }
        let valid = true;
        for (const [id, fieldStep] of Object.entries(numericSteps)) {
            if (fieldStep === target && !validateField(id, reveal)) valid = false;
        }
        if (target === 3 && reveal && !valid) find('[data-premissas]').open = true;
        return valid;
    }

    function data() {
        const values = {ativ: $('ativ').value, ano: Number($('ano').value)};
        for (const id of Object.keys(numericSteps)) values[id] = numberState(id).value;
        for (const id of flags) values[id] = $(id).checked;
        return values;
    }

    function updateSummaries() {
        const activity = activities[$('ativ').value];
        const revenue = numberState('fat');
        const profit = numberState('luc');
        const payroll = numberState('folha');
        const purchases = numberState('comp');
        const conditions = flags.filter(id => $(id).checked).length;
        const ratio = state => revenue.valid && state.valid ? pc(state.value / revenue.value) : '—';
        find('[data-resumo-empresa]').textContent = activity ? `${activity[0]}` : 'Escolha a atividade da empresa.';
        find('[data-margem]').textContent = ratio(profit);
        find('[data-fator-r]').textContent = ratio(payroll);
        find('[data-compras]').textContent = ratio(purchases);
        const factor = revenue.valid && payroll.valid ? payroll.value / revenue.value : null;
        find('[data-nota-fator]').textContent = $('ativ').value === 'servFR' && factor !== null
            ? `Fator R de ${pc(factor)}: ${factor >= .28 ? 'Anexo III' : 'Anexo V'} neste cenário.`
            : 'Os percentuais acompanham os valores informados.';
        find('[data-resumo-passo="1"]').textContent = activity ? `${activity[0]}` : 'Atividade da empresa';
        find('[data-resumo-passo="2"]').textContent = revenue.valid ? fm(revenue.value) + ' de receita' : 'Receita, lucro e custos';
        find('[data-resumo-passo="3"]').textContent = conditions ? `${conditions} ${conditions === 1 ? 'condição marcada' : 'condições marcadas'}` : 'Nenhuma condição marcada';
        find('[data-hospital-nota]').hidden = $('ativ').value !== 'hosp';
        find('[data-financeiro-nota]').hidden = ! $('fFin').checked;
        if (ATIV[$('ativ').value]) $('alocLabel').textContent = ATIV[$('ativ').value].loc === 'ICMS' ? 'Alíquota de ICMS' : 'Alíquota de ISS';
    }

    function updateNavigation() {
        next.disabled = step !== 4 && !validStep(step);
        back.disabled = step === 1;
        next.innerHTML = step === 4 ? 'Nova simulação' : step === 3 ? 'Ver comparação <span aria-hidden="true">→</span>' : 'Continuar <span aria-hidden="true">→</span>';
        back.textContent = step === 4 ? 'Voltar às condições' : 'Voltar';
        const notes = {
            1: validStep(1) ? 'Atividade definida.' : 'Escolha uma atividade para continuar.',
            2: validStep(2) ? 'Valores prontos para a comparação.' : 'Preencha os quatro valores anuais.',
            3: validStep(3) ? 'Tudo pronto. Confira a comparação.' : 'Revise as alíquotas em “Ajustar alíquotas e encargos”.',
            4: 'Você pode voltar e comparar outro cenário.',
        };
        find('[data-nav-nota]').textContent = notes[step];
        all('[data-passo]').forEach(button => {
            const target = Number(button.dataset.passo);
            button.disabled = target > reached;
            button.dataset.completo = String(target < reached);
            if (target === step) button.setAttribute('aria-current', 'step');
            else button.removeAttribute('aria-current');
        });
    }

    function renderResult() {
        const values = data();
        const {R, y, out} = calc(values);
        const years = Array.from({length: 8}, (_, index) => calc({...values, ano: 2026 + index}));
        const ids = ['real', 'pres', 'sn', 'snh'];
        $('annual').innerHTML = '<table class="rt-annual-table"><caption class="rt-muted">Valores em reais por ano</caption><thead><tr><th scope="col">Ano</th>' +
            ids.map(id => '<th scope="col">' + names[id] + '</th>').join('') + '</tr></thead><tbody>' +
            years.map(result => {
                const available = result.out.filter(regime => regime.elig && !regime.none);
                const minimum = available.length ? Math.min(...available.map(regime => regime.total)) : null;
                return '<tr><th scope="row">' + result.y + '</th>' + ids.map(id => {
                    const regime = result.out.find(item => item.id === id);
                    let content;
                    if (!regime) content = result.y === 2026 && id === 'snh' ? 'Disponível a partir de 2027' : 'Sem estimativa';
                    else if (regime.none) content = 'Sem estimativa';
                    else if (!regime.elig) content = 'Impedimento informado';
                    else content = '<strong>' + fm(regime.total) + '</strong>' +
                        (Math.abs(regime.total - minimum) < .005 ? '<small>Menor estimativa</small>' : '');
                    return '<td data-label="' + names[id] + '">' + content + '</td>';
                }).join('') + '</tr>';
            }).join('') + '</tbody></table>';

        const eligible = out.filter(regime => regime.elig && !regime.none).sort((a, b) => a.total - b.total);
        const best = eligible[0];
        const second = eligible[1];
        const year = y === 2033 ? '2033 em diante' : String(y);
        $('sub').textContent = `${year} · Receita anual de ${fm(R)}`;
        if (best) {
            const difference = second ? second.total - best.total : null;
            const comparison = difference === null
                ? 'Único regime calculado sem impedimento informado neste cenário.'
                : difference > .005
                    ? `<strong>${fm(difference)} a menos por ano</strong> em relação a ${esc(names[second.id].toLowerCase())}.`
                    : 'Os menores totais estão empatados neste cenário.';
            $('verdict').innerHTML = `<p class="rt-verdict-label">Menor carga estimada em ${y}</p><div class="rt-verdict-main"><div><h3>${esc(names[best.id])}</h3><p class="rt-muted">${best.status === 'must' ? 'Lucro real obrigatório pelas condições informadas.' : 'Entre os regimes sem impedimento informado.'}</p></div><div class="rt-verdict-value">${fm(best.total)}<small>por ano · ${pc(best.total / R)} da receita</small></div></div><div class="rt-savings">${comparison}</div>`;
            find('[data-resumo-passo="4"]').textContent = names[best.id];
        } else {
            $('verdict').innerHTML = '<div class="rt-verdict-empty"><h3>Este cenário precisa de apuração específica</h3><p>As condições informadas exigem regras que o modelo não calcula. Confira os impedimentos e as notas de cada regime.</p></div>';
            find('[data-resumo-passo="4"]').textContent = 'Apuração específica';
        }
        const sorted = [...out].sort((a, b) => {
            const aEligible = a.elig && !a.none;
            const bEligible = b.elig && !b.none;
            return Number(bEligible) - Number(aEligible) || a.total - b.total;
        });
        $('list').innerHTML = sorted.map(regime => {
            const isBest = regime === best;
            const status = regime.status === 'must' ? ['must', 'Obrigatório'] : !regime.elig ? ['no', 'Impedimento informado'] : isBest ? ['best', 'Menor carga'] : ['ok', 'Sem impedimento informado'];
            const total = regime.none ? '<p class="rt-unavailable">Sem estimativa para este cenário</p>' : `<div class="total">${fm(regime.total)}</div><p class="rt-regime-rate">por ano · ${pc(regime.total / R)} da receita</p>`;
            const bar = regime.total > 0 && !regime.none ? `<div class="bar" aria-hidden="true">${regime.items.filter(item => item[2] > 0).map(item => `<i style="width:${item[2] / regime.total * 100}%;background:var(${COLORS[item[0]]})"></i>`).join('')}</div>` : '';
            const lines = regime.items.length ? `<dl class="rt-tax-lines">${regime.items.map(item => `<div><dt><span class="sw" style="background:var(${COLORS[item[0]]})"></span>${esc(item[1])}</dt><dd>${fm(item[2])}</dd></div>`).join('')}</dl>` : '';
            const notes = [...regime.why.map(note => `<li class="why">${esc(note)}</li>`), ...regime.notes.map(note => `<li>${esc(note)}</li>`)];
            const details = `<details class="rt-breakdown"><summary>${regime.none ? 'Ver condições e observações' : 'Ver composição e observações'}</summary>${lines}${notes.length ? `<ul class="notes">${notes.join('')}</ul>` : ''}</details>`;
            const warning = regime.why.length ? `<p class="rt-regime-warning">${esc(regime.why[0])}${regime.why.length > 1 ? ' Veja os demais impedimentos abaixo.' : ''}</p>` : '';
            const mode = regime.id === 'sn' && y >= 2027 ? '<p class="rt-muted">CBS/IBS no DAS</p>' : regime.id === 'snh' ? '<p class="rt-muted">CBS/IBS por fora do DAS</p>' : '';
            return `<article class="reg${isBest ? ' best' : ''}" data-regime="${regime.id}"><div class="reghead"><div><h3 class="regname">${esc(names[regime.id])}</h3>${mode}</div><span class="chip ${status[0]}">${status[1]}</span></div>${total}${bar}${warning}${details}</article>`;
        }).join('');
        const parameters = [
            ['Atividade', activities[values.ativ][0]], ['Ano do detalhamento', year],
            ['Faturamento anual', fm(values.fat)], ['Lucro anual', fm(values.luc)],
            ['Salários e pró-labore', fm(values.folha)], ['Compras com crédito tributário', fm(values.comp)],
            [ATIV[values.ativ].loc, pc(values.aloc / 100)], ['CBS / IBS de referência', `${pc(values.cbs / 100)} / ${pc(values.ibs / 100)}`],
            ['Encargos / CPP do Anexo IV', `${pc(values.enc / 100)} / ${pc(values.cpp4 / 100)}`],
            ['Condições marcadas', String(flags.filter(id => values[id]).length)],
        ];
        find('[data-parametros]').innerHTML = `<dl class="rt-param-grid">${parameters.map(([label, value]) => `<div><dt>${esc(label)}</dt><dd>${esc(value)}</dd></div>`).join('')}</dl>`;
    }

    function showStep(target, focus = true) {
        if (target > step) {
            for (let prior = 1; prior < target; prior++) {
                if (!validStep(prior, true)) { target = prior; break; }
            }
        }
        step = target;
        reached = Math.max(reached, step);
        root.dataset.etapaAtual = String(step);
        all('[data-etapa]').forEach(panel => panel.hidden = Number(panel.dataset.etapa) !== step);
        find('[data-etapa-contador]').textContent = `Etapa ${step} de 4`;
        find('[data-etapa-heading]').textContent = titles[step][0];
        find('[data-etapa-descricao]').textContent = titles[step][1];
        if (step === 4) renderResult();
        else {
            $('annual').replaceChildren();
            $('verdict').replaceChildren();
            $('list').replaceChildren();
        }
        updateSummaries();
        updateNavigation();
        if (focus) {
            const heading = find('[data-etapa-titulo]');
            heading.focus({preventScroll: true});
            heading.scrollIntoView({block: 'start', behavior: 'instant'});
        }
    }

    function onChange(event) {
        const input = event.target;
        if (input.name === 'atividade') {
            $('ativ').value = input.value;
            $('aloc').value = String(ATIV[input.value].aliq).replace('.', ',');
            touched.delete('aloc');
        }
        if (numericSteps[input.id]) {
            touched.add(input.id);
            validateField(input.id);
        }
        updateSummaries();
        updateNavigation();
        if (step === 4 && input.id === 'ano') renderResult();
        // A result is always regenerated from the current answers when entering step 4.
        if (step !== 4) {
            $('annual').replaceChildren();
            $('verdict').replaceChildren();
            $('list').replaceChildren();
            find('[data-resumo-passo="4"]').textContent = 'Compare os regimes';
        }
    }

    form.addEventListener('input', onChange);
    form.addEventListener('change', onChange);
    form.addEventListener('submit', event => { event.preventDefault(); if (!next.disabled) next.click(); });
    all('.money input').forEach(input => input.addEventListener('blur', () => {
        touched.add(input.id);
        const state = numberState(input.id);
        if (state.valid && numericSteps[input.id] === 2) input.value = state.value.toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        validateField(input.id);
        updateSummaries();
        updateNavigation();
    }));
    root.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button || !root.contains(button) || button.disabled) return;
        if (button.dataset.passo) showStep(Number(button.dataset.passo));
        else if (button.dataset.editar) showStep(Number(button.dataset.editar));
        else if (button.dataset.acao === 'voltar') showStep(Math.max(1, step - 1));
        else if (button.dataset.acao === 'continuar') {
            if (step === 4) {
                form.reset();
                $('ativ').value = '';
                $('ano').value = initialYear;
                all('details').forEach(details => details.open = false);
                touched.clear();
                reached = 1;
                Object.keys(numericSteps).forEach(id => validateField(id));
                showStep(1);
            } else if (validStep(step, true)) showStep(step + 1);
        }
    });
    if (window.AssistenteCalculo) {
        const salvo = window.AssistenteCalculo.estado();
        const valores = salvo.dados || {};
        for (const id of ['ativ', 'ano', ...Object.keys(numericSteps), ...flags]) {
            if (valores[id] === undefined || valores[id] === null) continue;
            if (flags.includes(id)) $(id).checked = Boolean(valores[id]);
            else $(id).value = typeof valores[id] === 'number' && id !== 'ano' ? String(valores[id]).replace('.', ',') : valores[id];
        }
        all('[name="atividade"]').forEach(radio => radio.checked = radio.value === $('ativ').value);
        const capturar = () => {
            const dados = {};
            for (const id of ['ativ', 'ano', ...Object.keys(numericSteps), ...flags]) dados[id] = flags.includes(id) ? $(id).checked : $(id).value;
            window.AssistenteCalculo.changed({editor: 'tributario', etapa: String(step), dados});
        };
        root.addEventListener('input', capturar);
        root.addEventListener('change', capturar);
        root.addEventListener('click', () => setTimeout(capturar, 0));
        showStep(Math.min(4, Math.max(1, Number(salvo.etapa) || 1)), false);
    } else {
        showStep(1, false);
    }

};
window.initSimuladorRegimesTributarios();
})();
