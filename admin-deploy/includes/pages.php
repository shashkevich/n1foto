<?php
declare(strict_types=1);

function adminSitePages(): array
{
    $pages = [
        [
            'id' => 'home',
            'title' => 'Главная',
            'path' => '/',
            'group' => 'Основное',
            'pageJson' => 'db/main-page-cards.json',
            'imageUpload' => [
                'directory' => 'img/main-page/uploads',
                'sections' => ['main'],
            ],
            'data' => [
                'cards' => 'db/main-page-cards.json',
                'seasonal' => 'db/seasonal-showcase.json',
                'template' => 'index.html',
            ],
            'modules' => [
                [
                    'id' => 'seasonal-showcase',
                    'title' => 'Сезонная витрина',
                    'description' => 'Праздничное оформление, таймер, карточки подарков и порядок показа',
                    'status' => 'active',
                ],
                [
                    'id' => 'manual-home-cards',
                    'title' => 'Карточки услуг',
                    'description' => 'Изображения и подписи карточек на главной странице',
                    'status' => 'active',
                ],
                [
                    'id' => 'preview',
                    'title' => 'Предпросмотр страницы',
                    'description' => 'Открыть главную страницу и проверить изменения',
                    'status' => 'active',
                ],
            ],
        ],
        [
            'id' => 'shary',
            'title' => 'Ёлочные игрушки',
            'path' => '/shary.html',
            'group' => 'Сувениры',
            'pageJson' => 'db/pages/shary.json',
            'manualSections' => ['shary'],
            'imageUpload' => [
                'directory' => 'img/shary/uploads',
                'sections' => ['shary'],
            ],
            'data' => [
                'cards' => 'db/pages/shary.json#shary',
                'seo' => 'php/seo.php#/shary.html',
                'template' => 'shary.html',
            ],
            'modules' => [
                [
                    'id' => 'seo',
                    'title' => 'SEO и заголовок',
                    'description' => 'Title, description, keywords и H1 из php/seo.php',
                    'status' => 'planned',
                ],
                [
                    'id' => 'manual-copy-prices',
                    'title' => 'Карточки товаров',
                    'description' => 'Фото, название, описание, цены по количеству и примечания',
                    'status' => 'active',
                ],
                [
                    'id' => 'preview',
                    'title' => 'Предпросмотр страницы',
                    'description' => 'Быстрая ссылка на текущую страницу сайта',
                    'status' => 'active',
                ],
            ],
        ],
        [
            'id' => 'listovki',
            'title' => 'Листовки',
            'path' => '/listovki.html',
            'group' => 'Полиграфия',
            'manualEditor' => [
                'api' => '/api/manual-section-json.php?page=listovki',
                'source' => 'db/poligrafy.json#listovki-cifra',
                'sections' => ['listovki-cifra'],
            ],
            'data' => [
                'prices' => 'db/poligrafy.json#listovki,listovki-cifra',
                'seo' => 'php/seo.php#/listovki.html',
                'template' => 'listovki.html',
            ],
            'modules' => [
                [
                    'id' => 'seo',
                    'title' => 'SEO и заголовок',
                    'description' => 'Title, description, keywords и H1 из php/seo.php',
                    'status' => 'planned',
                ],
                [
                    'id' => 'poligrafy-prices',
                    'title' => 'Офсетная печать',
                    'description' => 'Импорт CSV партнера, коэффициенты, ручные правки и сохранение',
                    'status' => 'active',
                    'href' => '/prices.php?site_page=listovki',
                ],
                [
                    'id' => 'manual-copy-prices',
                    'title' => 'Цифровая печать',
                    'description' => 'Ручное редактирование карточек и цен без загрузки прайса',
                    'status' => 'active',
                ],
                [
                    'id' => 'notice',
                    'title' => 'Текст над калькулятором',
                    'description' => 'Предупреждение о примерной стоимости на странице',
                    'status' => 'planned',
                ],
            ],
        ],
        [
            'id' => 'vizitki',
            'title' => 'Визитки',
            'path' => '/vizitki.html',
            'group' => 'Полиграфия',
            'pageJson' => 'db/pages/vizitki.json',
            'manualSections' => ['vizitki-cifra', 'vizitki-offset'],
            'imageUpload' => [
                'directory' => 'img/vizitki/uploads',
                'sections' => ['vizitki-cifra', 'vizitki-offset'],
            ],
            'data' => [
                'prices' => 'db/pages/vizitki.json',
                'seo' => 'php/seo.php#/vizitki.html',
                'template' => 'vizitki.html',
            ],
            'modules' => [
                [
                    'id' => 'seo',
                    'title' => 'SEO и заголовок',
                    'description' => 'Title, description, keywords и H1 из php/seo.php',
                    'status' => 'planned',
                ],
                [
                    'id' => 'manual-copy-prices',
                    'title' => 'Карточки и ручные цены',
                    'description' => 'Ручное редактирование карточек, таблиц, изображений и примечаний',
                    'status' => 'active',
                ],
            ],
        ],
        [
            'id' => 'buklety',
            'title' => 'Буклеты',
            'path' => '/buklety.html',
            'group' => 'Полиграфия',
            'data' => [
                'prices' => 'db/poligrafy.json#buklety',
                'seo' => 'php/seo.php#/buklety.html',
                'template' => 'buklety.html',
            ],
            'modules' => [
                [
                    'id' => 'seo',
                    'title' => 'SEO и заголовок',
                    'description' => 'Title, description, keywords и H1 из php/seo.php',
                    'status' => 'planned',
                ],
                [
                    'id' => 'poligrafy-prices',
                    'title' => 'Калькуляторы и цены',
                    'description' => 'Импорт CSV, коэффициенты, ручные правки и JSON',
                    'status' => 'active',
                    'href' => '/prices.php?site_page=buklety',
                ],
            ],
        ],
        [
            'id' => 'karmannye-kalendariki',
            'title' => 'Карманные календарики',
            'path' => '/karmannye-kalendariki.html',
            'group' => 'Полиграфия',
            'data' => [
                'prices' => 'db/poligrafy.json#karmannye-kalendariki',
                'seo' => 'php/seo.php#/karmannye-kalendariki.html',
                'template' => 'karmannye-kalendariki.html',
            ],
            'modules' => [
                [
                    'id' => 'poligrafy-prices',
                    'title' => 'Прайс партнера и доплаты',
                    'description' => 'Импорт CSV, коэффициенты, ручные цены, ламинация и скругление углов',
                    'status' => 'active',
                ],
                [
                    'id' => 'seo',
                    'title' => 'SEO и заголовок страницы',
                    'description' => 'Title, description, keywords и H1 из php/seo.php',
                    'status' => 'planned',
                ],
                [
                    'id' => 'preview',
                    'title' => 'Предпросмотр страницы',
                    'description' => 'Открыть страницу карманных календариков и проверить расчет',
                    'status' => 'active',
                ],
            ],
        ],
        [
            'id' => 'pechat-i-kopirovanie',
            'title' => 'Печать и копирование',
            'path' => '/pechat-i-kopirovanie.html',
            'group' => 'Полиграфия',
            'pageJson' => 'db/pages/pechat-i-kopirovanie.json',
            'manualSections' => ['copyandprint', 'chertezhy'],
            'imageUpload' => [
                'directory' => 'img/pechat-i-kopirovanie/uploads',
                'sections' => ['copyandprint', 'chertezhy'],
            ],
            'data' => [
                'prices' => 'db/pages/pechat-i-kopirovanie.json#copyandprint,chertezhy',
                'seo' => 'php/seo.php#/pechat-i-kopirovanie.html',
                'template' => 'pechat-i-kopirovanie.html',
            ],
            'modules' => [
                [
                    'id' => 'manual-copy-prices',
                    'title' => 'Карточки и ручные цены',
                    'description' => 'Заголовки, таблицы цен, примечания и изображения для документов и чертежей',
                    'status' => 'active',
                ],
                [
                    'id' => 'seo',
                    'title' => 'SEO и заголовок страницы',
                    'description' => 'Title, description, keywords и H1 из php/seo.php',
                    'status' => 'planned',
                ],
                [
                    'id' => 'preview',
                    'title' => 'Предпросмотр страницы',
                    'description' => 'Открыть страницу печати и копирования и проверить карточки',
                    'status' => 'active',
                ],
            ],
        ],
        [
            'id' => 'tablichki',
            'title' => 'Печать на пластике',
            'path' => '/tablichki.html',
            'group' => 'Реклама и оформление',
            'pageJson' => 'db/pages/tablichki.json',
            'manualSections' => ['plastic-sign', 'address-signs'],
            'productCards' => true,
            'imageUpload' => [
                'directory' => 'img/tablichki/uploads',
                'sections' => ['plastic-sign', 'address-signs'],
            ],
            'data' => [
                'prices' => 'db/pages/tablichki.json#plastic-sign,address-signs',
                'seo' => 'php/seo.php#/tablichki.html',
                'template' => 'tablichki.html',
            ],
            'modules' => [
                [
                    'id' => 'manual-copy-prices',
                    'title' => 'Калькулятор и адресные таблички',
                    'description' => 'Материалы, расчёт, изображения и цены адресных табличек по размерам',
                    'status' => 'active',
                ],
                [
                    'id' => 'seo',
                    'title' => 'SEO и заголовок страницы',
                    'description' => 'Title, description, keywords и H1 из php/seo.php',
                    'status' => 'planned',
                ],
                [
                    'id' => 'preview',
                    'title' => 'Предпросмотр страницы',
                    'description' => 'Открыть страницу печати на пластике и проверить расчет',
                    'status' => 'active',
                ],
            ],
        ],
        [
            'id' => 'nakleyki',
            'title' => 'Наклейки',
            'path' => '/nakleyki.html',
            'group' => 'Реклама и оформление',
            'pageJson' => 'db/pages/nakleyki.json',
            'manualSections' => ['stickers'],
            'imageUpload' => [
                'directory' => 'img/nakleyki/uploads',
                'sections' => ['stickers'],
            ],
            'data' => [
                'prices' => 'db/pages/nakleyki.json#stickers',
                'seo' => 'php/seo.php#/nakleyki.html',
                'template' => 'nakleyki.html',
            ],
            'modules' => [
                [
                    'id' => 'manual-copy-prices',
                    'title' => 'Материалы, калькуляторы и цены',
                    'description' => 'Тексты, прайсы, минимальные заказы и изображения всех материалов',
                    'status' => 'active',
                ],
                [
                    'id' => 'seo',
                    'title' => 'SEO и заголовок страницы',
                    'description' => 'Title, description, keywords и H1 из php/seo.php',
                    'status' => 'planned',
                ],
                [
                    'id' => 'preview',
                    'title' => 'Предпросмотр страницы',
                    'description' => 'Открыть страницу наклеек и проверить расчеты',
                    'status' => 'active',
                ],
            ],
        ],
        [
            'id' => 'plotternaya-rezka',
            'title' => 'Плоттерная резка',
            'path' => '/plotternaya-rezka.html',
            'group' => 'Реклама и оформление',
            'data' => [
                'calculator' => 'db/pages/nakleyki.json#stickers/vinyl-plotter-cutting',
                'seo' => 'php/seo.php#/plotternaya-rezka.html',
                'template' => 'plotternaya-rezka.html',
            ],
            'modules' => [
                [
                    'id' => 'shared-sticker-calculator',
                    'title' => 'Карточка плоттерной резки',
                    'description' => 'Общая карточка с разделом «Наклейки». Цены, текст и изображение редактируются на странице «Наклейки».',
                    'status' => 'active',
                    'href' => '/?page=nakleyki#manual-prices-editor',
                ],
                [
                    'id' => 'seo',
                    'title' => 'SEO и заголовок страницы',
                    'description' => 'Остальные настройки этой страницы будут редактироваться здесь независимо от общей карточки.',
                    'status' => 'planned',
                ],
                [
                    'id' => 'content',
                    'title' => 'Контент страницы',
                    'description' => 'Тексты и дополнительные блоки, которые относятся только к странице плоттерной резки.',
                    'status' => 'planned',
                ],
                [
                    'id' => 'preview',
                    'title' => 'Предпросмотр страницы',
                    'description' => 'Открыть страницу плоттерной резки и проверить общую карточку',
                    'status' => 'active',
                ],
            ],
        ],
        [
            'id' => 'pechat-na-odezhde',
            'title' => 'Печать на одежде',
            'path' => '/pechat-na-odezhde.html',
            'group' => 'Одежда и текстиль',
            'pageJson' => 'db/pages/pechat-na-odezhde.json',
            'manualSections' => ['print-methods'],
            'imageUpload' => [
                'directory' => 'img/odezhda/uploads',
                'sections' => ['print-methods'],
            ],
            'data' => [
                'prices' => 'db/pages/pechat-na-odezhde.json#print-methods',
                'seo' => 'php/seo.php#/pechat-na-odezhde.html',
                'template' => 'pechat-na-odezhde.html',
            ],
            'modules' => [
                [
                    'id' => 'seo',
                    'title' => 'SEO и заголовок',
                    'description' => 'Title, description, keywords и H1 из php/seo.php',
                    'status' => 'planned',
                ],
                [
                    'id' => 'manual-copy-prices',
                    'title' => 'Методы печати и цены',
                    'description' => 'Ручное редактирование карточек, калькуляторов, изображений и примечаний',
                    'status' => 'active',
                ],
                [
                    'id' => 'preview',
                    'title' => 'Предпросмотр страницы',
                    'description' => 'Открыть текущую страницу сайта и проверить калькуляторы',
                    'status' => 'active',
                ],
            ],
        ],
    ];

    $pages[] = [
        'id' => 'sostavlenie-kollagey',
        'title' => 'Коллажи и реставрация',
        'path' => '/sostavlenie-kollagey.html',
        'group' => 'Фотоуслуги',
        'pageJson' => 'db/pages/sostavlenie-kollagey.json',
        'manualSections' => ['kollagi', 'restoration'],
        'imageUpload' => ['directory' => 'img/collages/uploads', 'sections' => ['kollagi', 'restoration']],
        'data' => ['cards' => 'db/pages/sostavlenie-kollagey.json#kollagi', 'template' => 'sostavlenie-kollagey.html'],
        'modules' => [
            ['id' => 'manual-copy-prices', 'title' => 'Карточка коллажей и цены', 'description' => 'Фото 4:3, заголовок, описание и таблица цен', 'status' => 'active'],
            ['id' => 'preview', 'title' => 'Предпросмотр страницы', 'description' => 'Открыть страницу коллажей и проверить изменения', 'status' => 'active'],
        ],
    ];

    foreach ([
        ['rollup', 'Мобильные стенды', 'rollup'],
        ['vyshivka', 'Машинная вышивка', 'vyshivka'],
        ['ruchki', 'Ручки', 'ruchki'],
        ['shirokofrmatnaya-pechat', 'Широкоформатная печать', 'shirokofrmatnaya-pechat'],
        ['pechat-na-bannere', 'Печать баннеров', 'banner'],
        ['srochnoe-foto', 'Фото на документы', 'srochnoe-foto'],
    ] as [$id, $title, $section]) {
        $pages[] = [
            'id' => $id, 'title' => $title, 'path' => '/' . $id . '.html',
            'group' => $id === 'srochnoe-foto' ? 'Фотоуслуги' : 'Реклама и оформление',
            'pageJson' => 'db/pages/' . $id . '.json',
            'manualSections' => [$section],
            'imageUpload' => ['directory' => 'img/' . $id . '/uploads', 'sections' => [$section]],
            'data' => ['cards' => 'db/pages/' . $id . '.json', 'template' => $id . '.html'],
            'modules' => [
                ['id' => 'manual-copy-prices', 'title' => 'Карточки и содержимое', 'description' => 'Фото, заголовки, тексты, контакты и цены', 'status' => 'active'],
                ['id' => 'preview', 'title' => 'Предпросмотр страницы', 'description' => 'Открыть страницу сайта', 'status' => 'active'],
            ],
        ];
    }

    return array_merge($pages, adminProductSitePages());
}

function adminProductSitePages(): array
{
    $definitions = [
        ['magnity', 'Магниты', 'Сувениры', ['magnity'], 'magnity'],
        ['pechat-na-podushkah', 'Печать на подушках', 'Сувениры', ['podushki'], 'pillows'],
        ['pechat-na-sumkah', 'Печать на сумках', 'Одежда и текстиль', ['shoppery'], 'bags'],
        ['pazly', 'Пазлы', 'Сувениры', ['puzzles'], 'puzzles'],
        ['kovriki', 'Коврики для мыши', 'Сувениры', ['kovriki'], 'pads'],
        ['ocifrovka-videokasset', 'Оцифровка видеокассет', 'Фотоуслуги', ['ocifrovka'], 'ocifrovka'],
        ['vlagostoykie-ramki', 'Влагостойкие рамки', 'Фотоуслуги', ['vlagostoykie-ramki'], 'vlagostoykie-ramki'],
        ['printcanvas', 'Печать на холсте', 'Фотоуслуги', ['canvas-standard', 'canvas-styles'], 'holsty'],
        ['pechat-na-kruzhkah', 'Печать на кружках', 'Сувениры', ['kruzhki'], 'kruzhki'],
        ['butylki', 'Бутылки с печатью', 'Сувениры', ['butylki'], 'butylki'],
        ['bage', 'Бейджи', 'Реклама и оформление', ['bages'], 'bages'],
        ['insta-pechat', 'Печать фото Polaroid', 'Фотоуслуги', ['polaroid'], 'polaroid'],
        ['bloknoty', 'Блокноты с фотографией', 'Сувениры', ['bloknoty'], 'bloknoty'],
        ['broshurovka', 'Брошюровка', 'Полиграфия', ['broshurovka'], 'broshurovka'],
        ['kalendari', 'Календари', 'Полиграфия', ['kalendari'], 'kalendari'],
    ];

    return array_map(static function (array $definition): array {
        [$id, $title, $group, $sections, $imageDirectory] = $definition;
        $json = 'db/pages/' . $id . '.json';

        return [
            'id' => $id,
            'title' => $title,
            'path' => '/' . $id . '.html',
            'group' => $group,
            'pageJson' => $json,
            'manualSections' => $sections,
            'productCards' => true,
            'imageUpload' => [
                'directory' => 'img/' . $imageDirectory . '/uploads',
                'sections' => array_values(array_diff($sections, ['canvas-standard'])),
            ],
            'data' => [
                'cards' => $json . '#' . implode(',', $sections),
                'seo' => 'php/seo.php#/' . $id . '.html',
                'template' => $id . '.html',
            ],
            'modules' => [
                [
                    'id' => 'manual-copy-prices',
                    'title' => 'Карточки товаров и цены',
                    'description' => 'Фото, название, описание, условия цен и примечания',
                    'status' => 'active',
                ],
                [
                    'id' => 'preview',
                    'title' => 'Предпросмотр страницы',
                    'description' => 'Открыть страницу на основном сайте и проверить изменения',
                    'status' => 'active',
                ],
            ],
        ];
    }, $definitions);
}

function adminSitePageById(string $id): ?array
{
    foreach (adminSitePages() as $page) {
        if ($page['id'] === $id) {
            return $page;
        }
    }

    return null;
}

function adminDefaultSitePage(): array
{
    return adminSitePages()[0];
}

function adminSitePagesByGroup(): array
{
    $groups = [];

    foreach (adminSitePages() as $page) {
        $groups[$page['group']][] = $page;
    }

    return $groups;
}

function adminPublicSiteBaseUrl(): string
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));

    if (strpos($host, 'admin.n1foto.com') !== false) {
        return 'https://n1foto.com';
    }

    return 'http://n1foto-test';
}

function adminPublicSiteUrl(string $path): string
{
    return rtrim(adminPublicSiteBaseUrl(), '/') . '/' . ltrim($path, '/');
}
