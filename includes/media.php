<?php
// Médias vérifiés (200 OK au moment de l'intégration) :
// - Photos libres Wikimedia Commons : djembé (série « Djembé Forla »), djembé du Ghana,
//   Adama Dramé (maître djembé malien), tambours traditionnels du Sénégal.
// - Photos Unsplash (musique live) en complément.
// - Vidéos Mixkit (aperçus libres, page « african drums ») : 45547, 45548.
function photo_discipline(string $discipline): string {
    $map = [
        'Piano' => 'https://images.unsplash.com/photo-1520523839897-bd0b52f945a0?auto=format&fit=crop&w=1100&q=80',
        'Guitare' => 'https://images.unsplash.com/photo-1510915361894-db8b60106cb1?auto=format&fit=crop&w=1100&q=80',
        'Chant' => 'https://images.unsplash.com/photo-1511671782779-c97d3d27a1d4?auto=format&fit=crop&w=1100&q=80',
        'Percussions' => 'https://upload.wikimedia.org/wikipedia/commons/thumb/1/1f/Djemb%C3%A9_Forla_09.jpg/1280px-Djemb%C3%A9_Forla_09.jpg',
        'Saxophone' => 'https://images.unsplash.com/photo-1415201364774-f6f0bb35f28f?auto=format&fit=crop&w=1100&q=80',
        'Théorie musicale' => 'https://images.unsplash.com/photo-1465847899084-d164df4dedc6?auto=format&fit=crop&w=1100&q=80',
        'Violon' => 'https://images.unsplash.com/photo-1465847899084-d164df4dedc6?auto=format&fit=crop&w=1100&q=80',
        'Batterie' => 'https://images.unsplash.com/photo-1519892300165-cb5542fb47c7?auto=format&fit=crop&w=1100&q=80',
        'Trompette' => 'https://images.unsplash.com/photo-1415201364774-f6f0bb35f28f?auto=format&fit=crop&w=1100&q=80',
    ];
    return $map[$discipline] ?? 'https://images.unsplash.com/photo-1516450360452-9312f5e86fc7?auto=format&fit=crop&w=1100&q=80';
}
function icone_discipline(string $discipline): string {
    $map = [
        'Piano' => 'fa-solid fa-keyboard',
        'Guitare' => 'fa-solid fa-guitar',
        'Chant' => 'fa-solid fa-microphone-lines',
        'Percussions' => 'fa-solid fa-drum',
        'Saxophone' => 'fa-solid fa-wind',
        'Théorie musicale' => 'fa-solid fa-book-open',
        'Violon' => 'fa-solid fa-music',
        'Batterie' => 'fa-solid fa-drum',
        'Trompette' => 'fa-solid fa-bullhorn',
    ];
    return $map[$discipline] ?? 'fa-solid fa-music';
}
function galerie_photos(): array {
    return [
        ['src' => 'https://upload.wikimedia.org/wikipedia/commons/thumb/1/1f/Djemb%C3%A9_Forla_09.jpg/1280px-Djemb%C3%A9_Forla_09.jpg', 'titre' => 'Djembé — percussion ouest-africaine', 'credit' => 'Wikimedia Commons'],
        ['src' => 'https://upload.wikimedia.org/wikipedia/commons/a/a5/Adama_drame_kalanso.jpg', 'titre' => 'Adama Dramé, maître du djembé (Mali)', 'credit' => 'Wikimedia Commons'],
        ['src' => 'https://upload.wikimedia.org/wikipedia/commons/thumb/e/ed/A_Djembe_drum%2C_Ghana.jpg/1280px-A_Djembe_drum%2C_Ghana.jpg', 'titre' => 'Djembé artisanal du Ghana', 'credit' => 'Wikimedia Commons'],
        ['src' => 'https://upload.wikimedia.org/wikipedia/commons/b/bd/11_Tambours_traditionnels_rassemblement_Ndiaganiao_Senegal_2026.jpg', 'titre' => 'Tambours traditionnels — Sénégal', 'credit' => 'Wikimedia Commons'],
        ['src' => 'https://upload.wikimedia.org/wikipedia/commons/thumb/d/dc/Djemb%C3%A9_Forla_12.jpg/1280px-Djemb%C3%A9_Forla_12.jpg', 'titre' => 'Rythme et transmission', 'credit' => 'Wikimedia Commons'],
        ['src' => 'https://images.unsplash.com/photo-1510915361894-db8b60106cb1?auto=format&fit=crop&w=1100&q=80', 'titre' => 'Guitare en concert', 'credit' => 'Unsplash'],
        ['src' => 'https://images.unsplash.com/photo-1511671782779-c97d3d27a1d4?auto=format&fit=crop&w=1100&q=80', 'titre' => 'Chant et présence scénique', 'credit' => 'Unsplash'],
        ['src' => 'https://images.unsplash.com/photo-1519892300165-cb5542fb47c7?auto=format&fit=crop&w=1100&q=80', 'titre' => 'Batterie — groove et coordination', 'credit' => 'Unsplash'],
        ['src' => 'https://images.unsplash.com/photo-1520523839897-bd0b52f945a0?auto=format&fit=crop&w=1100&q=80', 'titre' => 'Piano — lecture et technique', 'credit' => 'Unsplash'],
    ];
}
function galerie_videos(): array {
    return [
        ['src' => 'https://assets.mixkit.co/videos/45547/45547-360.mp4', 'titre' => 'Percussions africaines en performance', 'poster' => 'https://upload.wikimedia.org/wikipedia/commons/thumb/1/1f/Djemb%C3%A9_Forla_09.jpg/1280px-Djemb%C3%A9_Forla_09.jpg'],
        ['src' => 'https://assets.mixkit.co/videos/45548/45548-360.mp4', 'titre' => 'Rythmes de tambours — ambiance atelier', 'poster' => 'https://upload.wikimedia.org/wikipedia/commons/thumb/d/dc/Djemb%C3%A9_Forla_12.jpg/1280px-Djemb%C3%A9_Forla_12.jpg'],
    ];
}
