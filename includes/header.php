
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

$pageTitle = $pageTitle ?? 'Dashboard';
$user = current_user();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?> | <?= APP_NAME ?></title>

    <script src="https://cdn.tailwindcss.com"></script>

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        payvora: {
                            navy: '#202124',
                            primary: '#4F46E5',
                            secondary: '#6366F1',
                            light: '#EEF2FF',
                            background: '#F6F8FC',
                            surface: '#FFFFFF',
                            border: '#E5E7EB',
                            muted: '#64748B'
                        }
                    },
                    fontFamily: {
                        sans: ['Inter', 'sans-serif']
                    },
                    boxShadow: {
                        soft: '0 1px 3px rgba(15, 23, 42, 0.06)',
                        card: '0 2px 8px rgba(15, 23, 42, 0.04)'
                    },
                    borderRadius: {
                        'payvora': '16px'
                    }
                }
            }
        }
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <script src="https://unpkg.com/lucide@latest"></script>

    <link rel="stylesheet" href="<?= app_url('assets/css/style.css') ?>">
</head>

<body class="bg-payvora-background text-gray-800 font-sans antialiased">

    <div class="min-h-screen flex">
