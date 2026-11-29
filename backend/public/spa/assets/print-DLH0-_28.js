function e(e){if(!e)return``;let t={"&":`&amp;`,"<":`&lt;`,">":`&gt;`,'"':`&quot;`,"'":`&#039;`};return String(e).replace(/[&<>"']/g,e=>t[e])}function t(t,n){let r=window.open(``,`_blank`);return r?(r.document.write(`<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>${e(t)}</title>
<style>
body{font-family:system-ui,sans-serif;padding:40px;max-width:720px;margin:0 auto;color:#0f172a}
h1{color:#0d9488;font-size:20px;border-bottom:3px solid #0d9488;padding-bottom:12px}
table{width:100%;border-collapse:collapse;margin-top:16px}
th,td{padding:8px;border-bottom:1px solid #e2e8f0;text-align:left;font-size:13px}
.muted{color:#64748b;font-size:12px}
@media print{.noprint{display:none}}
</style></head><body>${n}
<div class="noprint" style="margin-top:24px"><button onclick="window.print()">Imprimer / PDF</button></div>
</body></html>`),r.document.close(),!0):!1}function n(n){let r=e,i=n.status===`signed`,a=`
        <h1>Convention de stage · ${r(n.reference)}</h1>
        <p class="muted">Entre les soussignés, l'établissement, l'entreprise d'accueil et l'étudiant(e), il est convenu ce qui suit.</p>
        <table>
            <tr><th>Établissement</th><td>${r(n.establishment.name)}${n.establishment.address?` — `+r(n.establishment.address):``}</td></tr>
            <tr><th>Entreprise d'accueil</th><td>${r(n.company.name)}${n.company.address?` — `+r(n.company.address):``}${n.company.contact?` · Contact : `+r(n.company.contact):``}</td></tr>
            <tr><th>Étudiant(e)</th><td>${r(n.student.name)} · matricule ${r(n.student.matricule)} · ${r(n.student.level)}${n.student.ufr?` · `+r(n.student.ufr):``}</td></tr>
        </table>
        <h2 style="font-size:15px;margin-top:24px">Objet du stage</h2>
        <table>
            <tr><th>Intitulé</th><td>${r(n.internship.title)}</td></tr>
            <tr><th>Durée</th><td>${r(n.internship.duration_weeks)} semaine(s)</td></tr>
            <tr><th>Lieu</th><td>${r(n.internship.location||`À préciser`)}</td></tr>
        </table>
        <p style="margin-top:24px;font-size:13px">Statut : <strong>${i?`Signée`+(n.signed_at?` le `+r(n.signed_at):``):`En attente de signature`}</strong></p>
        <div style="display:flex;justify-content:space-between;margin-top:48px;font-size:13px">
            <div style="width:45%;border-top:1px solid #334155;padding-top:6px">Pour l'établissement</div>
            <div style="width:45%;border-top:1px solid #334155;padding-top:6px">Pour l'entreprise</div>
        </div>
        <div style="margin-top:24px;font-size:13px;width:45%;border-top:1px solid #334155;padding-top:6px">Signature de l'étudiant(e)</div>`;return t(`Convention de stage ${n.reference}`,a)}export{n,e as r,t};