// Mesmo ajuste de App\Support\Placa::normalizar: letra O/Q no lugar do zero, I no lugar do 1
// (e o contrário nas posições de letra). A 5ª posição aceita os dois e fica como está.
const PARA_NUMERO = { O: '0', Q: '0', I: '1' };
const PARA_LETRA = { 0: 'O', 1: 'I' };

export function corrigirPlaca(valor) {
    const p = String(valor || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
    if (p.length !== 7) return p;
    return [...p].map((c, i) => {
        if (i <= 2) return PARA_LETRA[c] ?? c;
        if (i === 3 || i >= 5) return PARA_NUMERO[c] ?? c;
        return c;
    }).join('');
}
