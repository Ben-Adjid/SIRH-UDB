import { useEffect, useState } from 'react';
import api from '../services/api';

// Identité de l'établissement : chargée une seule fois, puis partagée entre les pages.
const DEFAULT = { name: 'Établissement', short_name: 'ETS' };
let cached = null;
let pending = null;

const fetchEstablishment = () => {
    if (cached) return Promise.resolve(cached);
    if (!pending) {
        pending = api.get('/public/establishment')
            .then((res) => { cached = res.data; return cached; })
            .catch(() => DEFAULT)
            .finally(() => { pending = null; });
    }
    return pending;
};

export default function useEstablishment() {
    const [establishment, setEstablishment] = useState(cached || DEFAULT);

    useEffect(() => {
        let active = true;
        fetchEstablishment().then((data) => { if (active) setEstablishment(data); });
        return () => { active = false; };
    }, []);

    return establishment;
}
