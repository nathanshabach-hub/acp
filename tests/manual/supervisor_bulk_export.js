const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

async function main() {
    const template = fs.readFileSync(path.join(__dirname, '../../templates/Users/bulksupervisoraccess.php'), 'utf8');
    const script = template.match(/<script>([\s\S]*?)<\/script>/)[1];
    const handlers = {};
    let download;
    let blob;
    let printCount = 0;
    const rows = [
        ['Supervisor', 'Supervisor ID', 'Single-use setup code', 'Expires (server time)'],
        ['=HYPERLINK("https://example.invalid")', 'SUP-10', '0123456789ABCDEF', '2026-12-09 10:00:00'],
        ['Name, "Example"', 'SUP-11', 'FEDCBA9876543210', '2026-12-09 10:00:00'],
    ].map(row => ({cells: row.map(textContent => ({textContent}))}));
    vm.runInNewContext(script, {
        Blob,
        URL: {
            createObjectURL(value) { blob = value; return 'blob:fixture'; },
            revokeObjectURL(value) { assert.equal(value, 'blob:fixture'); },
        },
        window: {print() { printCount++; }},
        setTimeout(callback) { callback(); },
        document: {
            getElementById(id) { return {addEventListener(event, callback) { handlers[id] = callback; }}; },
            querySelectorAll(selector) { assert.equal(selector, '#supervisor-setup-codes tr'); return rows; },
            createElement() { return {click() { download = this.download; }, remove() {}}; },
            body: {appendChild() {}},
        },
    });
    handlers['print-supervisor-codes']();
    handlers['download-supervisor-codes']();
    assert.equal(printCount, 1);
    assert.equal(download, 'supervisor-setup-codes.csv');
    assert.equal(blob.type, 'text/csv;charset=utf-8');
    const bytes = Buffer.from(await blob.arrayBuffer());
    assert.equal(bytes.subarray(0, 3).toString('hex'), 'efbbbf');
    const csv = bytes.subarray(3).toString('utf8');
    assert.ok(csv.includes(`"'=HYPERLINK(""https://example.invalid"")","SUP-10"`));
    assert.ok(csv.includes('"Name, ""Example""","SUP-11"'));
    assert.equal((csv.match(/2026-12-09 10:00:00/g) || []).length, 2);
    console.log('Supervisor CSV and print checks passed.');
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
