<?php
declare(strict_types=1);

/**
 * Outputs shared Google Font (McLaren), Tailwind CDN config with the warm espresso/burgundy/cream
 * palette, and the shared theme stylesheet.
 */
function render_theme_head(string $assetPrefix = ''): void
{
    $prefix = $assetPrefix;
    ?>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=McLaren&display=swap" rel="stylesheet" />
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: {
            sans: ['McLaren', 'cursive', 'sans-serif'],
          },
          colors: {
            burgundy: '#6f1d1b',
            gold: '#bb9457',
            espresso: '#432818',
            copper: '#99582a',
            cream: '#ffe6a7',
            parchment: '#fff8e6',
          },
          maxWidth: {
            '6xl': '80rem',
            '7xl': '92rem',
          },
        },
      },
    };
  </script>
  <link rel="stylesheet" href="<?= htmlspecialchars($prefix . 'assets/css/theme.css', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" />
<?php
}
