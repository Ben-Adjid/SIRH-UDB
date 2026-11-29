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

// Convention de stage imprimable : mise en page sobre, signatures en bas de page
export function printConvention(doc) {
    const e = escapeHtml;
    const signed = doc.status === 'signed';
    const body = `
        <h1>Convention de stage · ${e(doc.reference)}</h1>
        <p class="muted">Entre les soussignés, l'établissement, l'entreprise d'accueil et l'étudiant(e), il est convenu ce qui suit.</p>
        <table>
            <tr><th>Établissement</th><td>${e(doc.establishment.name)}${doc.establishment.address ? ' — ' + e(doc.establishment.address) : ''}</td></tr>
            <tr><th>Entreprise d'accueil</th><td>${e(doc.company.name)}${doc.company.address ? ' — ' + e(doc.company.address) : ''}${doc.company.contact ? ' · Contact : ' + e(doc.company.contact) : ''}</td></tr>
            <tr><th>Étudiant(e)</th><td>${e(doc.student.name)} · matricule ${e(doc.student.matricule)} · ${e(doc.student.level)}${doc.student.ufr ? ' · ' + e(doc.student.ufr) : ''}</td></tr>
        </table>
        <h2 style="font-size:15px;margin-top:24px">Objet du stage</h2>
        <table>
            <tr><th>Intitulé</th><td>${e(doc.internship.title)}</td></tr>
            <tr><th>Durée</th><td>${e(doc.internship.duration_weeks)} semaine(s)</td></tr>
            <tr><th>Lieu</th><td>${e(doc.internship.location || 'À préciser')}</td></tr>
        </table>
        <p style="margin-top:24px;font-size:13px">Statut : <strong>${signed ? 'Signée' + (doc.signed_at ? ' le ' + e(doc.signed_at) : '') : 'En attente de signature'}</strong></p>
        <div style="display:flex;justify-content:space-between;margin-top:48px;font-size:13px">
            <div style="width:45%;border-top:1px solid #334155;padding-top:6px">Pour l'établissement</div>
            <div style="width:45%;border-top:1px solid #334155;padding-top:6px">Pour l'entreprise</div>
        </div>
        <div style="margin-top:24px;font-size:13px;width:45%;border-top:1px solid #334155;padding-top:6px">Signature de l'étudiant(e)</div>`;
    return openPrintWindow(`Convention de stage ${doc.reference}`, body);
}
