<?php
/**
 * 多语言支持系统
 */

// 定义语言包
$LANG_PACKS = [
    'zh-CN' => [ // 简体中文
        'name' => '简体中文',
        'msg' => '消息',
        'contacts' => '通讯录',
        'discover' => '发现',
        'me' => '我',
        'settings' => '设置',
        'add_friend' => '添加好友',
        'create_group' => '创建新群聊',
        'my_groups' => '我的群聊',
        'admin_backend' => '管理后台',
        'logout' => '退出登录',
        'login' => '登录',
        'register' => '注册',
        'total_chat' => '总群',
        'friend_requests' => '好友请求',
        'waiting_verify' => '等待验证',
        'my_friends' => '我的好友',
        'chat' => '聊天',
        'disband' => '解散',
        'accept' => '接受',
        'reject' => '拒绝',
        'search_add' => '搜索并添加',
        'search_username' => '输入用户名或昵称搜索...',
        'join' => '加入',
        'language' => '语言',
        'friends' => '好友',
        'groups' => '群聊',
    ],
    'zh-TW' => [ // 繁体中文
        'name' => '繁體中文',
        'msg' => '消息',
        'contacts' => '通訊錄',
        'discover' => '發現',
        'me' => '我',
        'settings' => '設定',
        'add_friend' => '添加好友',
        'create_group' => '創建新群聊',
        'my_groups' => '我的群聊',
        'admin_backend' => '管理後台',
        'logout' => '退出登錄',
        'login' => '登錄',
        'register' => '註冊',
        'total_chat' => '總群',
        'friend_requests' => '好友請求',
        'waiting_verify' => '等待驗證',
        'my_friends' => '我的好友',
        'chat' => '聊天',
        'disband' => '解散',
        'accept' => '接受',
        'reject' => '拒絕',
        'search_add' => '搜索並添加',
        'search_username' => '輸入用戶名或暱稱搜索...',
        'join' => '加入',
        'language' => '語言',
        'friends' => '好友',
        'groups' => '群聊',
    ],
    'en' => [ // 英语
        'name' => 'English',
        'msg' => 'Messages',
        'contacts' => 'Contacts',
        'discover' => 'Discover',
        'me' => 'Me',
        'settings' => 'Settings',
        'add_friend' => 'Add Friend',
        'create_group' => 'Create New Group',
        'my_groups' => 'My Groups',
        'admin_backend' => 'Admin',
        'logout' => 'Logout',
        'login' => 'Login',
        'register' => 'Register',
        'total_chat' => 'Public Chat',
        'friend_requests' => 'Friend Requests',
        'waiting_verify' => 'Pending Requests',
        'my_friends' => 'My Friends',
        'chat' => 'Chat',
        'disband' => 'Disband',
        'accept' => 'Accept',
        'reject' => 'Reject',
        'search_add' => 'Search & Add',
        'search_username' => 'Search by username or nickname...',
        'join' => 'Join',
        'language' => 'Language',
        'friends' => 'Friends',
        'groups' => 'Groups',
    ],
    'ja' => [ // 日语
        'name' => '日本語',
        'msg' => 'メッセージ',
        'contacts' => '連絡先',
        'discover' => '発見',
        'me' => '私',
        'settings' => '設定',
        'add_friend' => '友達追加',
        'create_group' => '新規グループ作成',
        'my_groups' => 'マイグループ',
        'admin_backend' => '管理画面',
        'logout' => 'ログアウト',
        'login' => 'ログイン',
        'register' => '新規登録',
        'total_chat' => '全体チャット',
        'friend_requests' => '友達リクエスト',
        'waiting_verify' => '承認待ち',
        'my_friends' => 'マイフレンド',
        'chat' => 'チャット',
        'disband' => '解散',
        'accept' => '承認',
        'reject' => '拒否',
        'search_add' => '検索・追加',
        'search_username' => 'ユーザー名かニックネームで検索...',
        'join' => '参加',
        'language' => '言語',
        'friends' => '友達',
        'groups' => 'グループ',
    ]
];

// 获取当前语言
function get_current_language() {
    global $LANG_PACKS;
    
    // 先检查URL参数
    if (isset($_GET['lang']) && isset($LANG_PACKS[$_GET['lang']])) {
        $lang = $_GET['lang'];
        setcookie('lang', $lang, time() + 365 * 24 * 60 * 60, '/');
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['lang'] = $lang;
        }
        return $lang;
    }
    
    // 再检查会话
    if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['lang']) && isset($LANG_PACKS[$_SESSION['lang']])) {
        return $_SESSION['lang'];
    }
    
    // 再检查Cookie
    if (isset($_COOKIE['lang']) && isset($LANG_PACKS[$_COOKIE['lang']])) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['lang'] = $_COOKIE['lang'];
        }
        return $_COOKIE['lang'];
    }
    
    // 默认简体中文
    return 'zh-CN';
}

// 获取语言包
function get_lang_pack() {
    global $LANG_PACKS;
    $lang = get_current_language();
    return $LANG_PACKS[$lang];
}

// 获取语言文本
function t($key, $default = '') {
    $pack = get_lang_pack();
    return isset($pack[$key]) ? $pack[$key] : $default;
}

// 获取可用语言列表
function get_available_languages() {
    global $LANG_PACKS;
    return $LANG_PACKS;
}
?>