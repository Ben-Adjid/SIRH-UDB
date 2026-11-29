import { escapeHtml } from './escape';

// Ouvre une page imprimable (attestation, relevé). Toutes les valeurs dynamiques
// doivent être passées par escapeHtml avant d'être insérées dans bodyHtml.
export function openPrintWindow(title, bodyHtml) {
    const w = window.open('', '_blank');
    if (!w) return false;
    w.document.write(`<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>${escapeHtml(title)}</title>
<style>
body{font-family:system-ui,sans-serif;padding:40px;max-width:720px;margin:0 auto;color:#0f172a}
h1{color:#0d9488;font-size:20px;border-bottom:3px solid #0d9488;padding-bottom:12px}
table{width:100%;border-collapse:collapse;margin-top:16px}
th,td{padding:8px;border-bottom:1px solid #e2e8f0;text-align:left;font-size:13px}
.muted{color:#64748b;font-size:12px}
@media print{.noprint{display:none}}
</style></head><body>${bodyHtml}
<div class="noprint" style="margin-top:24px"><button onclick="window.print()">Imprimer / PDF</button></div>
</body></html>`);
    w.document.close();
    return true;
}
