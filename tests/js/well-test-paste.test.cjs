const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const context={module:{exports:{}}};
vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../../public/assets/js/well-test-paste.js'),'utf8'),context);
const parser=context.module.exports;
const row='2026-12-01 10:30\t1200.25\t1.2\t0\t300\t110';
test('manual values preserve zero and optional cells',()=>{const r=parser.parse(row)[0];assert.equal(r.water_cut,0);assert.equal(r.gor,null);assert.equal(r.recorded_at,'2026-12-01 10:30:00');});
test('Excel header, CRLF, day-first dates and quoted notes',()=>{const r=parser.parse(parser.columns.join('\t')+'\r\n01/12/2026 10:30\t100\t1\t10\t100\t80\t20\t"First line\nSecond ""quoted"" line"\r\n');assert.equal(r.length,1);assert.equal(r[0].notes,'First line\nSecond "quoted" line');assert.equal(r[0].recorded_at,'2026-12-01 10:30:00');});
test('mixed invalid batches reject all with row number',()=>{assert.throws(()=>parser.parse(row+'\n2026-12-01 10:31\t1\t1\t101\t100\t80'),/Row 2.*water_cut/);});
test('invalid and ambiguous date formats reject',()=>{for(const date of ['2026-02-30 10:30','2026-12-01 24:00','12-01-2026 10:30','2026-12-01 10:60'])assert.throws(()=>parser.parse(row.replace('2026-12-01 10:30',date)));});
test('missing cells, swapped headers, decimals and oversized pastes reject',()=>{assert.throws(()=>parser.parse('2026-12-01 10:30\t\t1\t0\t100\t80'),/oil_rate/);assert.throws(()=>parser.parse('recorded_at\tgas_rate\toil_rate\twater_cut\tpressure\ttemperature\n'+row),/Header/);assert.throws(()=>parser.parse(row.replace('1200.25','1,200.25')));assert.throws(()=>parser.parse(row.replace('1200.25','1.234')));assert.throws(()=>parser.parse(Array(501).fill(row).join('\n')),/500/);});
test('500 rows, blank trailing lines and quoted tab survive',()=>{assert.equal(parser.parse(Array(500).fill(row).join('\n')+'\n\n').length,500);assert.equal(parser.parse(row+'\t\t"A\tB"')[0].notes,'A\tB');});
test('unclosed quotes and headers without readings reject',()=>{assert.throws(()=>parser.parse(row+'\t\t"unfinished'),/quote/);assert.throws(()=>parser.parse(parser.columns.join('\t')),/1 and 500/);});

test('optional API, BS&W and SG columns survive Excel paste',()=>{const r=parser.parse(row+'\t\tSample\t35.1234\t12.5\t0.7\t1.02')[0];assert.equal(r.api_gravity,35.1234);assert.equal(r.bsw,12.5);assert.equal(r.gas_sg,0.7);assert.equal(r.water_sg,1.02);});
test('invalid optional fluid properties reject the whole paste',()=>{assert.throws(()=>parser.parse(row+'\t\t\t35\t101\t0.7\t1.02'),/bsw/);assert.throws(()=>parser.parse(row+'\t\t\t35\t10\t0\t1.02'),/gas_sg/);});
