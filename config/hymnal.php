<?php

return [
    'timeout' => (float) env('HYMNAL_TIMEOUT', 12),
    'cache_ttl' => (int) env('HYMNAL_CACHE_TTL', 86400 * 7),
    'collections' => [
        'pt-br-harpa' => [
            'name' => 'Harpa Cristã',
            'abbreviation' => 'HC',
            'language' => 'Portuguese',
            'language_code' => 'por',
            'description' => 'Hinário oficial com os 640 hinos clássicos da Harpa Cristã.',
            'offline_available' => true,
            'source_url' => env(
                'HYMNAL_HARPA_URL',
                'https://raw.githubusercontent.com/DanielLiberato/Harpa-Crista-JSON-640-Hinos-Completa/master/harpa_crista_640_hinos.json',
            ),
        ],
        'en-classic' => [
            'name' => 'Classic Christian Hymns',
            'abbreviation' => 'CCH',
            'language' => 'English',
            'language_code' => 'eng',
            'description' => 'Public-domain classic Christian hymns for worship and devotion.',
            'offline_available' => true,
            'source_url' => env('HYMNAL_EN_URL', ''),
            'fallback_hymns' => [
                [
                    'number' => 1,
                    'title' => 'Amazing Grace',
                    'chorus' => null,
                    'verses' => [
                        "Amazing grace! How sweet the sound\nThat saved a wretch like me!\nI once was lost, but now am found;\nWas blind, but now I see.",
                        "'Twas grace that taught my heart to fear,\nAnd grace my fears relieved;\nHow precious did that grace appear\nThe hour I first believed.",
                        "Through many dangers, toils and snares,\nI have already come;\n'Tis grace hath brought me safe thus far,\nAnd grace will lead me home.",
                        "When we've been there ten thousand years,\nBright shining as the sun,\nWe've no less days to sing God's praise\nThan when we'd first begun.",
                    ],
                ],
                [
                    'number' => 2,
                    'title' => 'Holy, Holy, Holy',
                    'chorus' => null,
                    'verses' => [
                        "Holy, holy, holy! Lord God Almighty!\nEarly in the morning our song shall rise to Thee;\nHoly, holy, holy, merciful and mighty!\nGod in three Persons, blessed Trinity!",
                        "Holy, holy, holy! All the saints adore Thee,\nCasting down their golden crowns around the glassy sea;\nCherubim and seraphim falling down before Thee,\nWho wert, and art, and evermore shalt be.",
                        "Holy, holy, holy! Lord God Almighty!\nAll Thy works shall praise Thy name, in earth, and sky, and sea;\nHoly, holy, holy; merciful and mighty!\nGod in three Persons, blessed Trinity!",
                    ],
                ],
                [
                    'number' => 3,
                    'title' => 'It Is Well With My Soul',
                    'chorus' => "It is well with my soul,\nIt is well, it is well with my soul.",
                    'verses' => [
                        "When peace, like a river, attendeth my way,\nWhen sorrows like sea billows roll;\nWhatever my lot, Thou hast taught me to say,\nIt is well, it is well with my soul.",
                        "My sin—oh, the bliss of this glorious thought!—\nMy sin, not in part but the whole,\nIs nailed to the cross, and I bear it no more,\nPraise the Lord, praise the Lord, O my soul!",
                        "And Lord, haste the day when my faith shall be sight,\nThe clouds be rolled back as a scroll;\nThe trump shall resound, and the Lord shall descend,\nEven so, it is well with my soul.",
                    ],
                ],
            ],
        ],
        'es-himnario' => [
            'name' => 'Himnario Cristiano',
            'abbreviation' => 'HC-ES',
            'language' => 'Spanish',
            'language_code' => 'spa',
            'description' => 'Himnos cristianos clásicos de dominio público para adoración.',
            'offline_available' => true,
            'source_url' => env('HYMNAL_ES_URL', ''),
            'fallback_hymns' => [
                [
                    'number' => 1,
                    'title' => 'Sublime Gracia',
                    'chorus' => null,
                    'verses' => [
                        "Sublime gracia del Señor\nQue a un pecador salvó;\nFui ciego mas hoy veo yo,\nPerdido y Él me halló.",
                        "Su gracia me enseñó a temer,\nMis dudas ahuyentó;\n¡Oh, cuán precioso fue a mi ser\nCuando Él me transformó!",
                        "En los peligros o aflicción\nQue yo he tenido aquí,\nSu gracia siempre me libró\nY me guiará feliz.",
                    ],
                ],
                [
                    'number' => 2,
                    'title' => 'Santo, Santo, Santo',
                    'chorus' => null,
                    'verses' => [
                        "¡Santo! ¡Santo! ¡Santo! Señor Omnipotente,\nSiempre el labio mío loores te dará.\n¡Santo! ¡Santo! ¡Santo! Te adoro reverente,\nDios en tres Personas, bendita Trinidad.",
                        "¡Santo! ¡Santo! ¡Santo! La gloria de tu nombre\nVemos en tus obras en cielo, tierra y mar.\n¡Santo! ¡Santo! ¡Santo! Te adorará todo hombre,\nDios en tres Personas, bendita Trinidad.",
                    ],
                ],
            ],
        ],
    ],
];
