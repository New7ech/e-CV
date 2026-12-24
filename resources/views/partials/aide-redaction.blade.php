{{-- Boutons « Proposer un profil » et « Reformuler les tâches » (formulaire du CV et fiche).
     Un bouton data-aide="profil|taches" remplit la zone de texte de son bloc data-aide-bloc. --}}
<script>
    (function () {
        const routes = { profil: @js(route('cv.rediger.profil')), taches: @js(route('cv.rediger.taches')) };
        const jeton = @js(csrf_token());
        const civilite = @js($civilite ?? null);

        const elements = (bouton) => {
            const bloc = bouton.closest('[data-aide-bloc]');
            return { zone: bloc.querySelector('textarea'), etat: bloc.querySelector('[data-aide-etat]'), retour: bloc.querySelector('[data-aide-retour]') };
        };
        const ecrire = (zone, texte) => {
            zone.value = texte;
            // Alpine (x-model) et l'aperçu suivent l'événement « input ».
            zone.dispatchEvent(new Event('input', { bubbles: true }));
        };

        // Seules les informations utiles au texte partent : ni nom, ni contacts, ni photo.
        const donnees = (bouton, zone) => {
            const envoi = new FormData();
            const formulaire = new FormData(bouton.form);
            if (bouton.dataset.aide === 'taches') {
                const prefixe = zone.name.replace('[description]', '');
                ['poste', 'entreprise', 'description'].forEach((cle) => envoi.append(cle, formulaire.get(prefixe + '[' + cle + ']') || ''));
                return envoi;
            }
            for (const [cle, valeur] of formulaire) {
                if (/^(titre|objectif|langues|civilite)$|^(experiences|educations|skills)\[/.test(cle)) envoi.append(cle, valeur);
            }
            if (civilite && !envoi.has('civilite')) envoi.append('civilite', civilite);
            return envoi;
        };

        document.addEventListener('click', async function (evenement) {
            const retour = evenement.target.closest('[data-aide-retour]');
            if (retour) {
                const { zone, etat } = elements(retour);
                if (retour.propose === zone.value) {
                    ecrire(zone, retour.ancien);
                    etat.textContent = 'Votre texte est remis.';
                } else {
                    etat.textContent = 'Le texte a changé depuis : il est gardé tel quel.';
                }
                retour.hidden = true;
                return;
            }

            const bouton = evenement.target.closest('[data-aide]');
            if (!bouton) return;

            const { zone, etat, retour: annuler } = elements(bouton);
            const ancien = zone.value;
            bouton.disabled = true;
            annuler.hidden = true;
            etat.textContent = 'Rédaction en cours, patientez quelques secondes…';

            try {
                const reponse = await fetch(routes[bouton.dataset.aide], {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': jeton },
                    body: donnees(bouton, zone),
                });
                const resultat = await reponse.json();
                if (!reponse.ok) {
                    etat.textContent = reponse.status === 422 ? resultat.message
                        : reponse.status === 429 ? 'Trop de demandes à la suite : attendez une minute.'
                        : reponse.status === 419 || reponse.status === 401 ? 'La session a expiré : reconnectez-vous dans un autre onglet, puis rechargez cette page.'
                        : 'La rédaction a échoué. Réessayez.';
                    return;
                }
                if (zone.value !== ancien) {
                    etat.textContent = 'Vous avez modifié le texte entre-temps : il est gardé tel quel.';
                    return;
                }
                etat.textContent = resultat.message;
                if (resultat.texte !== ancien) {
                    ecrire(zone, resultat.texte);
                    if (ancien.trim() !== '') {
                        annuler.ancien = ancien;
                        annuler.propose = zone.value;
                        annuler.hidden = false;
                    }
                }
            } catch (e) {
                etat.textContent = 'Pas de réponse : vérifiez la connexion internet et réessayez.';
            } finally {
                bouton.disabled = false;
            }
        });
    })();
</script>
