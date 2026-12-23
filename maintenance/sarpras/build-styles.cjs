const fs=require('fs'),path=require('path');
const base=path.resolve(__dirname,'../..');
function closing(s,start){let depth=1,quote='',comment=false;for(let i=start;i<s.length;i++){const c=s[i],n=s[i+1];if(comment){if(c==='*'&&n==='/'){comment=false;i++;}continue;}if(quote){if(c==='\\'){i++;continue;}if(c===quote)quote='';continue;}if(c==='/'&&n==='*'){comment=true;i++;continue;}if(c==='"'||c==="'"){quote=c;continue;}if(c==='{')depth++;if(c==='}'&&!--depth)return i;}throw Error('Unclosed CSS');}
function selectors(s){let result=[],start=0,depth=0,quote='';for(let i=0;i<s.length;i++){const c=s[i];if(quote){if(c==='\\'){i++;continue;}if(c===quote)quote='';continue;}if(c==='"'||c==="'"){quote=c;continue;}if(c==='('||c==='[')depth++;if(c===')'||c===']')depth--;if(c===','&&!depth){result.push(s.slice(start,i));start=i+1;}}result.push(s.slice(start));return result.map(x=>{x=x.trim();return /^(?:body|main|:root)(?=$|[\s.:#\[])/.test(x)?x.replace(/^(?:body|main|:root)/,'.sarpras-module'):'.sarpras-module '+x;}).join(', ');}
function scope(css){css=css.replace(/\/\*[\s\S]*?\*\//g,'');let result='',p=0;while(p<css.length){const at=css.indexOf('{',p);if(at<0)break;const pre=css.slice(p,at).trim(),end=closing(css,at+1),inside=css.slice(at+1,end);result+=(pre.startsWith('@')?pre+' {\n'+scope(inside):selectors(pre)+' { '+inside)+' }\n';p=end+1;}return result.replace(/[ \t]+$/gm,'');}
fs.writeFileSync(base+'/assets/sarpras/aptd.css','/* AR-219: component styles scoped to the APTD content area. Sources: app.css, theme.css. */\n'+scope(fs.readFileSync(base+'/assets/sarpras/app.css','utf8'))+scope(fs.readFileSync(base+'/assets/sarpras/theme.css','utf8'))+`
.sarpras-module { --blue:var(--aptd-blue); --blue-dark:#184677; --blue-soft:#edf3f9; --ink:var(--aptd-ink); --muted:var(--aptd-muted); --line:var(--aptd-line); --bg:var(--aptd-bg); --shadow:0 3px 14px rgba(16,36,61,.04); padding:0; font-family:inherit; font-size:14px; background:transparent; color:var(--aptd-ink); min-width:0; }
.sarpras-module h1 { font-size:25px; font-weight:700; line-height:1.3; color:var(--aptd-ink); }
.sarpras-module h2 { font-size:17px; font-weight:650; color:var(--aptd-ink); }
.sarpras-module h3 { font-size:15px; font-weight:650; }
.sarpras-module .breadcrumb { background:transparent; padding:0; color:var(--aptd-muted); margin-bottom:20px; }
.sarpras-module .primary { background:var(--aptd-blue); background-image:none; color:#fff; box-shadow:none; }
.sarpras-module .primary:hover { background:#184677; }
.sarpras-module .primary:focus-visible, .sarpras-module input:focus-visible, .sarpras-module select:focus-visible { outline:2px solid var(--aptd-blue); outline-offset:2px; }
.sarpras-module .panel, .sarpras-module .stat-card, .sarpras-module .filters { border-radius:10px; }
.sarpras-module .panel-heading { background:#f8fafc; }
.sarpras-module .panel, .sarpras-module .stat-card { border-color:var(--aptd-line); background:#fff; box-shadow:var(--shadow); }
.sarpras-module .filters { border-color:var(--aptd-line); border-left:1px solid var(--aptd-line); background:#fff; }
.sarpras-module .monitoring-hero { border-color:#23506f; background:linear-gradient(115deg,#183a5b,#235c9b); box-shadow:var(--shadow); }
.sarpras-module .monitoring-hero h1 { font-size:27px; }
.sarpras-module .monitoring-stats .stat-card { border-color:var(--aptd-line); background:#fff; }
.sarpras-module .monitoring-stats .stat-card .stat-top { color:var(--aptd-muted); }
.sarpras-module .monitoring-stats .stat-card .stat-number { color:var(--aptd-ink); }
.sarpras-module .monitoring-stats .stat-card small { color:var(--aptd-muted); }
.sarpras-module .monitoring-stats .stat-card .stat-icon { color:var(--aptd-blue); background:var(--blue-soft); }
.sarpras-module .button { text-decoration:none; }
.sarpras-module .pagination { margin:0; border-radius:0; }
.sarpras-module .badge { display:inline-block; }
.sarpras-module .permission-card { display:flex; gap:10px; align-items:flex-start; border:1px solid var(--aptd-line); padding:14px; border-radius:8px; cursor:pointer; }
.sarpras-module .permission-card input { margin-top:4px; accent-color:var(--aptd-blue); }
.sarpras-module .permission-card small, .sarpras-module .permission-card strong { display:block; font-size:13px; }
.sarpras-module [data-employee-results] { display:grid; gap:4px; }
.sarpras-module [data-employee-results] button { text-align:left; padding:10px; border:1px solid var(--aptd-line); border-radius:6px; background:#f8fafc; }
@media(max-width:1199px) { .sarpras-module .filters { grid-template-columns:repeat(2,minmax(0,1fr)); } .sarpras-module .filter-actions { grid-column:1/-1; } }
@media(max-width:767px) { .sarpras-module h1, .sarpras-module .monitoring-hero h1 { font-size:22px; } .sarpras-module .page-heading { flex-direction:column; } .sarpras-module .heading-actions { flex-wrap:wrap; } .sarpras-module .stats-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } .sarpras-module .panel-heading { flex-wrap:wrap; } }
@media(max-width:479px) { .sarpras-module .filters, .sarpras-module .info-grid { grid-template-columns:1fr; } .sarpras-module .gallery { grid-template-columns:repeat(2,minmax(0,1fr)); } .sarpras-module .stats-grid.three { grid-template-columns:1fr; } .sarpras-module .heading-actions .button { white-space:normal; } }
`);
