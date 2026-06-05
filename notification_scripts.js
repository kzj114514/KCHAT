        let lastNotificationId = 0;
        let notificationsQueue = [];
        let isNotificationVisible = false;
        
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
            const message = data.message_type === 'image' ? '发送了一张图片'
                          : data.message_type === 'video' ? '发送了一段视频'
                          : data.message_type === 'file' ? '发送了一个文件'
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
            card.style.transition = 'opacity 0.3s';
            card.style.opacity = '0';
            setTimeout(() => {
                if (card.parentElement) {
                    card.parentElement.removeChild(card);
                }
            }, 300);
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
        
        function initNotifications() {
            const popup = document.createElement('div');
            popup.id = 'notificationPopup';
            popup.className = 'notification-popup';
            document.body.appendChild(popup);
            
            if (isLoggedIn) {
                checkForNewMessages();
                setInterval(checkForNewMessages, 10000);
            }
        }