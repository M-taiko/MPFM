const fs=require('node:fs'),path=require('node:path'),sass=require('sass');
const root=path.resolve(__dirname,'..');
for(const direction of ['','-rtl']){
 const source=path.join(root,'public/assets/scss'+direction+'/style.scss');
 const input=fs.readFileSync(source,'utf8').replace(/^@import\s+["']bootstrap\/[^"']+["'];?\s*$/gm,'');
 const output=sass.compileString(input,{loadPaths:[path.dirname(source)],style:'compressed',logger:{warn(){},debug(){}}});
 fs.writeFileSync(path.join(root,'public/assets/css'+direction+'/style.css'),output.css+'\n');
}
process.stdout.write('Built the theme without Bootstrap 4 foundation rules.\n');
