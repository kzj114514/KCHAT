    <style>
        .notification-popup {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            max-width: 380px;
        }
        .notification-card {
            background: white;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            padding: 18px;
            margin-bottom: 12px;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            gap: 14px;
            align-items: flex-start;
            position: relative;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }
        .notification-card:hover {
            transform: translateX(-4px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.12);
            border-color: #444;
        }
        .notification-avatar {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #444;
            flex-shrink: 0;
            background: #e0e0e0;
        }
        .notification-avatar-placeholder {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: #e0e0e0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #666;
            font-size: 16px;
            flex-shrink: 0;
            border: 2px solid #444;
        }
        .notification-content {
            flex: 1;
            min-width: 0;
        }
        .notification-title {
            font-weight: 600;
            color: #444;
            font-size: 14px;
            margin-bottom: 6px;
        }
        .notification-message {
            color: #444;
            font-size: 14px;
            line-height: 1.5;
            overflow: hidden;
            text-overflow: ellipsis;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
        }
        .notification-time {
            font-size: 12px;
            color: #888;
            margin-top: 8px;
        }
        .notification-close {
            position: absolute;
            top: 10px;
            right: 10px;
            background: transparent;
            border: none;
            width: 24px;
            height: 24px;
            cursor: pointer;
            font-size: 18px;
            color: #aaa;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
        }
        .notification-close:hover {
            color: #444;
            transform: scale(1.1);
        }
        
        @media (max-width: 768px) {
            .notification-popup {
                top: 12px;
                right: 12px;
                left: 12px;
                max-width: none;
            }
            .notification-card {
                padding: 14px;
            }
            .notification-avatar, .notification-avatar-placeholder {
                width: 38px;
                height: 38px;
            }
        }
    </style>
    <script>
        const isLoggedIn = <?php echo $is_logged_in ? 'true' : 'false'; ?>;
        let lastNotificationId = 0;
        
        function showNotification(data) {
            const popup = document.getElementById('notificationPopup');
            if (!popup) return;
            
            const card = document.createElement('div');
            card.className = 'notification-card';
            card.dataset.messageId = data.id;
            card.onclick = function() {
                window.location.href = 'chat.php';
            };
            
            const avatarHtml = data.avatar 
                ? `<img src="${data.avatar}" alt="头像" class="notification-avatar">`
                : `<div class="notification-avatar-placeholder">U</div>`;
            
            const displayName = data.display_name || data.username;
            const message = data.message_type === 'image' ? '图片'
                : data.message_type === 'video' ? '视频'
                : data.message_type === 'file' ? '文件'
                : (data.message || '').substring(0, 100);
            
            card.innerHTML = `
                <button class="notification-close" onclick="event.stopPropagation(); closeNotification(this.parentElement);">×</button>
                ${avatarHtml}
                <div class="notification-content">
                    <div class="notification-title">${escapeHtml(displayName)} 在总群</div>
                    <div class="notification-message">${escapeHtml(message)}</div>
                    <div class="notification-time">${data.created_at}</div>
                </div>
            `;
            
            popup.appendChild(card);
            
            setTimeout(() => {
                closeNotification(card);
            }, 8000);
        }
        
        function closeNotification(card) {
            if (card.parentNode) {
                card.parentNode.removeChild(card);
            }
        }
        
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        function checkForNewMessages() {
            if (!isLoggedIn) return;
            
            fetch('check_notifications.php')
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.messages && data.messages.length > 0) {
                        data.messages.forEach(msg => {
                            if (msg.id > lastNotificationId) {
                                showNotification(msg);
                                lastNotificationId = msg.id;
                            }
                        });
                    }
                })
                .catch(error => console.error('检查消息失败:', error));
        }
        
        document.addEventListener('DOMContentLoaded', function() {
            const popup = document.createElement('div');
            popup.id = 'notificationPopup';
            popup.className = 'notification-popup';
            document.body.appendChild(popup);
            
            if (isLoggedIn) {
                checkForNewMessages();
                setInterval(checkForNewMessages, 10000);
            }
        });
    </script>
