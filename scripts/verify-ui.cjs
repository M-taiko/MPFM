const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'..');
function walk(dir){return fs.readdirSync(dir,{withFileTypes:true}).flatMap(e=>e.isDirectory()?walk(path.join(dir,e.name)):[path.join(dir,e.name)]);}
const files=walk(path.join(root,'resources/views')).filter(f=>f.endsWith('.blade.php'));
const problems=[];
for(const file of files){const source=fs.readFileSync(file,'utf8');
 if(/data-toggle=["'](?:modal|tab|pill|dropdown|collapse|tooltip|popover)["']|data-dismiss=|bootstrap4|datatables.net-bs4/i.test(source))problems.push(path.relative(root,file));
}
assert.deepEqual(problems,[],'Unmigrated Bootstrap 4 views');
const version=require(path.join(root,'node_modules/bootstrap/package.json')).version;
assert.equal(Number(version.split('.')[0]),5,'Bootstrap must be version 5');
for(const file of ['public/assets/plugins/bootstrap/css/bootstrap.min.css','public/assets/plugins/bootstrap/css/bootstrap.rtl.min.css','public/assets/plugins/bootstrap/js/bootstrap.bundle.min.js','public/assets/plugins/datatable/js/dataTables.bootstrap5.min.js','public/assets/css/app-ux.css'])assert.ok(fs.existsSync(path.join(root,file)),file);
for(const dir of ['css','css-rtl'])assert.doesNotMatch(fs.readFileSync(path.join(root,'public/assets',dir,'style.css'),'utf8'),/\.col-md-12\{flex:/,'Theme must not reintroduce the Bootstrap 4 grid');
console.log('Verified Bootstrap '+version+', '+files.length+' Blade sources and LTR/RTL assets.');
