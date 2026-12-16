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
                            // Gmail-inspired core palette
                            navy: '#202124',
                            primary: '#1a73e8',      // Google Blue
                            primaryHover: '#1557b0',
                            secondary: '#174ea6',
                            light: '#e8f0fe',         // Soft blue surface
                            background: '#f6f8fc',    // Classic Gmail background
                            surface: '#ffffff',
                            border: '#dadce0',
                            muted: '#5f6368',
                            subtle: '#f1f3f4',
                            success: '#137333',
                            warning: '#b06000',
                            danger: '#c5221f'
                        }
                    },
                    fontFamily: {
                        sans: ['Inter', 'system-ui', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'Roboto', 'sans-serif']
                    },
                    boxShadow: {
                        soft: '0 1px 2px 0 rgba(60, 64, 67, 0.08), 0 1px 3px 1px rgba(60, 64, 67, 0.06)',
                        card: '0 1px 2px 0 rgba(60, 64, 67, 0.05), 0 1px 3px 1px rgba(60, 64, 67, 0.04)',
                        elevated: '0 1px 3px 0 rgba(60, 64, 67, 0.12), 0 4px 8px 3px rgba(60, 64, 67, 0.08)'
                    },
                    borderRadius: {
                        'payvora': '12px',
                        'gmail': '8px'
                    },
                    fontSize: {
                        '2xs': '0.6875rem'
                    }
                }
            }
        }
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <script src="https://unpkg.com/lucide@latest"></script>

    <link rel="stylesheet" href="<?= app_url('assets/css/style.css') ?>">
</head>

<body class="bg-payvora-background text-payvora-navy font-sans antialiased">

    <div class="min-h-screen flex">
