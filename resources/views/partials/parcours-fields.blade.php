{{-- Dans le formulaire du CV ($choixRubriques), une rubrique décochée est masquée ; son contenu est gardé. --}}
{{-- Listes expériences / formations / compétences. Le x-data parent fournit experiences, educations, skills. --}}
<section class="mb-8 bg-white rounded-lg shadow-lg p-6"@isset($choixRubriques) x-show="actives.includes('experiences')" x-cloak @endisset>
    <h2 class="text-2xl font-bold border-b pb-2 mb-4">Expériences professionnelles</h2>
    <template x-for="(experience, index) in experiences" :key="index">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4 border p-4 rounded-lg">
            <div>
                <label class="block text-gray-700 font-bold mb-1">Poste</label>
                <input type="text" :name="'experiences[' + index + '][poste]'" class="w-full px-3 py-2 border rounded-lg" x-model="experience.poste">
            </div>
            <div>
                <label class="block text-gray-700 font-bold mb-1">Entreprise</label>
                <input type="text" :name="'experiences[' + index + '][entreprise]'" class="w-full px-3 py-2 border rounded-lg" x-model="experience.entreprise">
            </div>
            <div>
                <label class="block text-gray-700 font-bold mb-1">Période</label>
                <input type="text" :name="'experiences[' + index + '][periode]'" class="w-full px-3 py-2 border rounded-lg" x-model="experience.periode" placeholder="2022 - 2024">
            </div>
            <div class="md:col-span-2" data-aide-bloc>
                <label class="block text-gray-700 font-bold mb-1">Tâches (une par ligne)</label>
                <textarea :name="'experiences[' + index + '][description]'" rows="3" class="w-full px-3 py-2 border rounded-lg" x-model="experience.description" placeholder="Accueil des clients&#10;Tenue de la caisse"></textarea>
                @include('partials.aide-bouton', ['aide' => 'taches', 'libelle' => 'Reformuler les tâches'])
            </div>
            <div class="md:col-span-2 text-right">
                <button type="button" @click="experiences.splice(index, 1)" class="text-red-600 hover:text-red-800 font-semibold">Retirer</button>
            </div>
        </div>
    </template>
    <button type="button" @click="experiences.push({ poste: '', entreprise: '', periode: '', description: '' })" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Ajouter une expérience</button>
</section>

<section class="mb-8 bg-white rounded-lg shadow-lg p-6"@isset($choixRubriques) x-show="actives.includes('formation')" x-cloak @endisset>
    <h2 class="text-2xl font-bold border-b pb-2 mb-4">Formations</h2>
    <template x-for="(education, index) in educations" :key="index">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4 border p-4 rounded-lg">
            <div>
                <label class="block text-gray-700 font-bold mb-1">Diplôme</label>
                <input type="text" :name="'educations[' + index + '][diplome]'" class="w-full px-3 py-2 border rounded-lg" x-model="education.diplome">
            </div>
            <div>
                <label class="block text-gray-700 font-bold mb-1">Établissement</label>
                <input type="text" :name="'educations[' + index + '][etablissement]'" class="w-full px-3 py-2 border rounded-lg" x-model="education.etablissement">
            </div>
            <div>
                <label class="block text-gray-700 font-bold mb-1">Dates</label>
                <input type="text" :name="'educations[' + index + '][dates]'" class="w-full px-3 py-2 border rounded-lg" x-model="education.dates">
            </div>
            <div class="text-right self-end">
                <button type="button" @click="educations.splice(index, 1)" class="text-red-600 hover:text-red-800 font-semibold">Retirer</button>
            </div>
        </div>
    </template>
    <button type="button" @click="educations.push({ diplome: '', etablissement: '', dates: '' })" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Ajouter une formation</button>
</section>

<section class="mb-8 bg-white rounded-lg shadow-lg p-6"@isset($choixRubriques) x-show="actives.includes('competences')" x-cloak @endisset>
    <h2 class="text-2xl font-bold border-b pb-2 mb-4">Compétences</h2>
    <template x-for="(skill, index) in skills" :key="index">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-3 items-end">
            <div>
                <label class="block text-gray-700 font-bold mb-1">Compétence</label>
                <input type="text" :name="'skills[' + index + '][nom]'" class="w-full px-3 py-2 border rounded-lg" x-model="skill.nom">
            </div>
            <div>
                <label class="block text-gray-700 font-bold mb-1">Niveau</label>
                <input type="text" :name="'skills[' + index + '][niveau]'" class="w-full px-3 py-2 border rounded-lg" x-model="skill.niveau">
            </div>
            <div>
                <button type="button" @click="skills.splice(index, 1)" class="text-red-600 hover:text-red-800 font-semibold">Retirer</button>
            </div>
        </div>
    </template>
    <button type="button" @click="skills.push({ nom: '', niveau: '' })" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Ajouter une compétence</button>
</section>
