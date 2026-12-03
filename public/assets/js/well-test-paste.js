(function (root, factory) {
    const api = factory();
    if (typeof module === 'object' && module.exports) module.exports = api;
    else root.WellTestPaste = api;
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
    'use strict';
    const columns = ['recorded_at', 'oil_rate', 'gas_rate', 'water_cut', 'pressure', 'temperature', 'gor', 'notes', 'api_gravity', 'bsw', 'gas_sg', 'water_sg'];
    const limits = {oil_rate:[0,9999999999.99],gas_rate:[0,9999999999.99],water_cut:[0,100],pressure:[0,99999999.99],temperature:[-50,150],gor:[0,9999999999.99]};
    function date(value) {
        const input = String(value || '').trim();
        let m = input.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?$/);
        if (!m) {
            const d = input.match(/^(\d{2})\/(\d{2})\/(\d{4})[ T](\d{2}):(\d{2})(?::(\d{2}))?$/);
            if (d) m = [d[0],d[3],d[2],d[1],d[4],d[5],d[6]];
        }
        if (!m) throw Error('Use YYYY-MM-DD HH:mm or DD/MM/YYYY HH:mm for the measurement time.');
        const n = m.slice(1).map(v => Number(v || 0));
        const check = new Date(Date.UTC(n[0],n[1]-1,n[2],n[3],n[4],n[5]));
        if (n[0]<2000 || n[0]>2099 || check.getUTCFullYear()!==n[0] || check.getUTCMonth()!==n[1]-1 || check.getUTCDate()!==n[2] || check.getUTCHours()!==n[3] || check.getUTCMinutes()!==n[4] || check.getUTCSeconds()!==n[5]) throw Error('Measurement date or time is invalid.');
        return m[1]+'-'+m[2]+'-'+m[3]+' '+m[4]+':'+m[5]+':'+(m[6] || '00');
    }
    function normalize(row) {
        const out = {recorded_at:date(row.recorded_at)};
        Object.keys(limits).forEach(key => {
            const value = String(row[key] == null ? '' : row[key]).trim();
            if (key==='gor' && value==='') { out[key]=null; return; }
            if (!/^-?\d+(?:\.\d{1,2})?$/.test(value)) throw Error(key+': enter a number with at most 2 decimal places (decimal point, no thousands separator).');
            const number = Number(value), range=limits[key];
            if (!Number.isFinite(number) || number<range[0] || number>range[1]) throw Error(key+': value must be between '+range[0]+' and '+range[1]+'.');
            out[key] = number;
        });
        ['api_gravity','bsw','gas_sg','water_sg'].forEach(key=>{const value=String(row[key]??'').trim();if(!value){out[key]=null;return;}if(!/^-?\d+(?:\.\d{1,4})?$/.test(value))throw Error(key+': invalid number.');const n=Number(value), max={api_gravity:100,bsw:100,gas_sg:10,water_sg:5}[key];if(n<0 || n>max || (['gas_sg','water_sg'].includes(key) && n===0))throw Error(key+': value out of range.');out[key]=n;});
        out.notes = String(row.notes || '').trim() || null;
        if (out.notes && out.notes.length>2000) throw Error('Notes cannot exceed 2000 characters.');
        return out;
    }
    // Excel uses TSV, including quoted cells for tabs, embedded newlines and double quotes.
    function cells(text) {
        if (text.length>2000000) throw Error('Paste is too large. Use at most 500 rows.');
        const rows=[]; let row=[],cell='',quoted=false;
        const input=String(text).replace(/^\uFEFF/,'').replace(/\r\n/g,'\n').replace(/\r/g,'\n');
        for(let i=0;i<input.length;i++) {
            const c=input[i];
            if(c==='"') {
                if(quoted && input[i+1]==='"') {cell+='"';i++;}
                else if(quoted) quoted=false;
                else if(cell==='') quoted=true;
                else cell+=c;
            } else if(c==='\t' && !quoted) {row.push(cell);cell='';}
            else if(c==='\n' && !quoted) {row.push(cell);rows.push(row);row=[];cell='';}
            else cell+=c;
        }
        if(quoted) throw Error('An Excel cell has an unclosed quote. Copy the complete cells again.');
        row.push(cell);rows.push(row);
        return rows.filter(r=>r.some(c=>c.trim()!==''));
    }
    function parse(text) {
        let rows=cells(text);
        if(!rows.length) throw Error('Paste at least one reading.');
        const header=rows[0].map(v=>v.trim().toLowerCase().replace(/\s+/g,'_'));
        if(header[0]==='recorded_at') {
            if(header.length<6 || header.length>12 || header.some((v,i)=>v!==columns[i])) throw Error('Header order does not match the displayed columns. Use Copy column headers.');
            rows=rows.slice(1);
        }
        if(!rows.length || rows.length>500) throw Error('Paste between 1 and 500 readings.');
        return rows.map((row,index)=>{
            if(row.length<6 || row.length>12) throw Error('Row '+(index+1)+': expected 6 to 12 tab-separated columns. Copy cells directly from Excel.');
            const obj={};columns.forEach((key,i)=>obj[key]=row[i] || '');
            try{return normalize(obj);}catch(error){throw Error('Row '+(index+1)+': '+error.message);}
        });
    }
    return {columns,limits,normalize,parse};
});
