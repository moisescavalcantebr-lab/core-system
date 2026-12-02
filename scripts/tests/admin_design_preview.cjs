const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
const root = path.resolve(__dirname, '../..');
const output = path.join(root, 'output/admin-design');
fs.mkdirSync(output, {recursive:true});
const targets = ['core', ...fs.readdirSync(path.join(root,'bases')).filter(slug=>fs.existsSync(path.join(root,'bases',slug,'web/assets/css/core_admin.css')))];
const themes = ['dark','light'];
const read = p=>fs.readFileSync(p,'utf8').replace(/^\uFEFF/, '');
for (const target of targets) for (const theme of themes) {
 const prefix = target==='core' ? root : path.join(root,'bases',target);
 const css = ['core_base.css','admin/layout.css','admin/components.css','admin/system.css','themes/'+theme+'.css'].map(file=>read(path.join(prefix,'web/assets/css',file))).join('\n');
 const name = target==='core' ? 'Core' : target==='base' ? 'Base principal' : target[0].toUpperCase()+target.slice(1);
 const nav = targets.map(t=>'<a class="c-btn-secondary" href="/'+t+'-'+theme+'.html"'+(t===target?' aria-current="page"':'')+'>'+t+'</a>').join('');
 const html = '<!doctype html><html lang="pt-br"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Padrão visual — '+name+'</title><style>'+css+'</style></head><body class="c-app">'+
 '<div class="c-sidebar-overlay"></div><header class="c-header"><div class="c-header-inner"><div class="c-header-left"><button class="c-sidebar-toggle" type="button" aria-label="Abrir menu" onclick="document.querySelector(\'.c-sidebar\').classList.toggle(\'open\')">☰</button><span class="c-header-title">'+name+'</span></div><div class="c-header-user"><span class="c-user-name">Ambiente de demonstração</span><a class="c-header-action" href="/'+target+'-'+(theme==='dark'?'light':'dark')+'.html">Tema '+(theme==='dark'?'claro':'escuro')+'</a></div></div></header>'+
 '<div class="c-layout"><aside class="c-sidebar"><nav class="c-sidebar-nav"><div class="c-sidebar-section"><div class="c-sidebar-title">Principal</div><a class="c-sidebar-link active" href="#resumo">Visão geral</a><a class="c-sidebar-link" href="#cadastro">Cadastro</a><a class="c-sidebar-link" href="#historico">Histórico</a></div><div class="c-sidebar-section"><div class="c-sidebar-title">Sistema</div><a class="c-sidebar-link" href="#cadastro">Configurações</a></div></nav></aside>'+
 '<main class="c-content"><div class="c-page"><div class="c-page-header"><div><h1 class="c-page-title">'+name+' — padrão visual</h1><p class="c-page-subtitle">Componentes compartilhados, baseados no visual aprovado do Futebol.</p></div><div class="c-page-actions"><a class="c-btn-secondary" href="#cadastro">Novo registro</a><a class="c-btn-secondary" href="#historico">Ver histórico</a></div></div><div class="c-page-content">'+
 '<nav class="c-page-actions" aria-label="Prévia das bases">'+nav+'</nav><div class="c-dashboard-grid" id="resumo"><section class="c-dashboard-card"><h4>Gasto neste mês</h4><strong class="c-metric">R$ 480,00</strong><p>Exemplo de indicador financeiro</p></section><section class="c-dashboard-card"><h4>Último consumo</h4><strong class="c-metric">12,50 km/L</strong><p>Informação principal em destaque</p></section><section class="c-dashboard-card"><h4>Situação</h4><span class="c-badge c-badge--success">Atualizado</span><p>Dados fictícios para conferir o visual</p></section></div>'+
 '<form class="c-form" id="cadastro" onsubmit="event.preventDefault()"><section class="c-card"><div class="c-form-section-title"><h2>Registrar abastecimento</h2><p>O mesmo padrão de campos e ações em todos os módulos.</p></div><div class="c-form-grid" style="margin-top:18px"><div class="c-form-group"><label for="date">Data</label><input class="c-input" id="date" type="date" value="2026-10-29"></div><div class="c-form-group"><label for="km">Km do painel</label><input class="c-input" id="km" value="45.500"></div><div class="c-form-group"><label for="liters">Litros</label><input class="c-input" id="liters" value="40,000"></div><div class="c-form-group"><label for="amount">Valor gasto (R$)</label><input class="c-input" id="amount" value="240,00"></div></div><label class="c-check-label" style="margin-top:16px"><input type="checkbox" checked>Completou o tanque</label><div class="c-form-actions" style="margin-top:18px"><button class="c-btn-secondary c-form-save">Salvar abastecimento</button><button class="c-btn-secondary" type="reset">Limpar</button></div></section></form>'+
 '<section class="c-card" id="historico"><h2>Histórico</h2><div class="c-table-wrapper"><table class="c-table"><thead><tr><th>Data</th><th>Km do painel</th><th>Litros</th><th>Valor gasto</th><th>Consumo</th><th>Ações</th></tr></thead><tbody><tr><td>29/10/2026</td><td>45.500</td><td>40,000 L</td><td><strong>R$ 240,00</strong></td><td>12,50 km/L</td><td><a class="c-btn-secondary" href="#cadastro">Editar</a></td></tr><tr><td>10/10/2026</td><td>45.000</td><td>40,000 L</td><td><strong>R$ 240,00</strong></td><td>Ponto de partida</td><td><a class="c-btn-secondary" href="#cadastro">Editar</a></td></tr></tbody></table></div></section>'+
 '<section class="c-card"><h2>Formulário existente do Futebol</h2><form class="football-form" onsubmit="event.preventDefault()"><div class="c-form-grid"><div class="c-form-group"><label for="team">Nome do time</label><input class="c-input" id="team" placeholder="Exemplo de compatibilidade"></div><div class="c-form-group"><label for="category">Categoria</label><select class="c-input" id="category"><option>Principal</option><option>Base</option></select></div></div><button class="c-btn-secondary">Salvar configuração</button><input hidden class="c-input" value="não exibir"></form></section>'+
 '</div></div></main></div><footer class="c-footer"><p>Prévia local • dados de demonstração • '+name+'</p></footer></body></html>';
 fs.writeFileSync(path.join(output,target+'-'+theme+'.html'),html);
}
if (process.argv.includes('--serve')) {
 const server=http.createServer((req,res)=>{
  const name = new URL(req.url,'http://localhost').pathname.slice(1)||'core-dark.html';
  if (!/^[a-z-]+-(dark|light)\.html$/.test(name) || !fs.existsSync(path.join(output,name))) {res.writeHead(404);res.end();return;}
  res.writeHead(200,{'Content-Type':'text/html; charset=utf-8','Cache-Control':'no-store'}); res.end(read(path.join(output,name)));
 });
 server.listen(8765,'127.0.0.1',()=>console.log('Prévia em http://127.0.0.1:8765/core-dark.html'));
} else console.log('Prévias geradas: '+targets.length+' destinos × '+themes.length+' temas.');
