<?php
function get_bottom_nav($current_page) {
    $nav_items = [
        [
            'page' => 'index',
            'url' => 'index.php',
            'icon' => 'M',
            'label' => t('msg', '消息')
        ],
        [
            'page' => 'contacts',
            'url' => 'contacts.php',
            'icon' => 'C',
            'label' => t('contacts', '通讯录')
        ],
        [
            'page' => 'moments',
            'url' => 'moments.php',
            'icon' => 'F',
            'label' => t('discover', '发现')
        ],
        [
            'page' => 'me',
            'url' => 'me.php',
            'icon' => 'I',
            'label' => t('me', '我')
        ]
    ];
    
    ob_start();
    ?>
    <nav class="bottom-nav">
        <?php foreach ($nav_items as $item): ?>
            <a href="<?php echo $item['url']; ?>" class="nav-item <?php echo $current_page === $item['page'] ? 'active' : ''; ?>">
                <span class="nav-icon"><?php echo $item['icon']; ?></span>
                <span class="nav-label"><?php echo $item['label']; ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <?php
    return ob_get_clean();
}
?>
