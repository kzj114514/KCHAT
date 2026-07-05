// KCHAT 公共 JavaScript 工具函数

// 文件上传相关
var KChatUpload = {
    currentUploadType: '',
    fileInput: null,
    
    init: function(inputId) {
        this.fileInput = document.getElementById(inputId);
        if (!this.fileInput) return;
        
        var self = this;
        this.fileInput.addEventListener('change', function(e) {
            if (this.files.length > 0) {
                self.uploadFile(this.files[0], self.currentUploadType);
            }
        });
    },
    
    triggerUpload: function(type) {
        if (!this.fileInput) return;
        
        if (type === 'image') {
            this.fileInput.setAttribute('accept', 'image/*');
        } else if (type === 'video') {
            this.fileInput.setAttribute('accept', 'video/*');
        } else {
            this.fileInput.removeAttribute('accept');
        }
        
        this.currentUploadType = type;
        this.fileInput.click();
    },
    
    createUploadProgress: function() {
        var progressContainer = document.createElement('div');
        progressContainer.className = 'upload-progress';
        progressContainer.style.cssText = 'position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);background:white;padding:20px;border:1px solid #e0e0e0;border-radius:8px;z-index:3000;min-width:300px;box-shadow:0 10px 30px rgba(0,0,0,0.2);';
        
        var progressTitle = document.createElement('div');
        progressTitle.textContent = '上传中...';
        progressTitle.style.cssText = 'margin-bottom:10px;font-weight:600;color:#444;';
        
        var progressBar = document.createElement('div');
        progressBar.style.cssText = 'width:100%;height:20px;background:#f0f0f0;border-radius:10px;overflow:hidden;margin-bottom:10px;';
        
        var progressFill = document.createElement('div');
        progressFill.style.cssText = 'width:0%;height:100%;background:#444;transition:width 0.1s;';
        
        var progressText = document.createElement('div');
        progressText.textContent = '0%';
        progressText.style.cssText = 'text-align:center;font-size:14px;color:#666;';
        
        progressBar.appendChild(progressFill);
        progressContainer.appendChild(progressTitle);
        progressContainer.appendChild(progressBar);
        progressContainer.appendChild(progressText);
        
        document.body.appendChild(progressContainer);
        
        return {
            container: progressContainer,
            fill: progressFill,
            text: progressText,
            title: progressTitle,
            update: function(percent, status) {
                this.fill.style.width = percent + '%';
                this.text.textContent = percent + '%';
                if (status) {
                    this.title.textContent = status;
                }
            },
            close: function() {
                if (this.container.parentNode) {
                    this.container.parentNode.removeChild(this.container);
                }
            }
        };
    },
    
    uploadFile: function(file, type, callback) {
        var progress = this.createUploadProgress();
        var formData = new FormData();
        formData.append('file', file);
        formData.append('file_type', type);
        
        var xhr = new XMLHttpRequest();
        var self = this;
        
        xhr.upload.addEventListener('progress', function(event) {
            if (event.lengthComputable) {
                var percent = Math.round((event.loaded / event.total) * 100);
                progress.update(percent);
            }
        });
        
        xhr.addEventListener('load', function() {
            try {
                var data = JSON.parse(xhr.responseText);
                if (data.success) {
                    progress.update(100, '上传完成');
                    setTimeout(function() {
                        progress.close();
                        if (callback) callback(data, type);
                    }, 500);
                } else {
                    progress.update(0, '上传失败');
                    setTimeout(function() {
                        progress.close();
                        alert('上传失败: ' + data.error);
                    }, 500);
                }
            } catch (error) {
                progress.update(0, '上传错误');
                setTimeout(function() {
                    progress.close();
                    alert('上传过程中发生错误');
                }, 500);
            }
        });
        
        xhr.addEventListener('error', function() {
            progress.update(0, '上传错误');
            setTimeout(function() {
                progress.close();
                alert('上传过程中发生错误');
            }, 500);
        });
        
        xhr.open('POST', 'upload.php');
        xhr.send(formData);
    },
    
    insertFileToInput: function(textareaSelector, data, type) {
        var messageInput = document.querySelector(textareaSelector);
        if (!messageInput) return;
        
        if (type === 'image') {
            messageInput.value += ' [图片:' + data.file_path + '] ';
        } else if (type === 'video') {
            messageInput.value += ' [视频:' + data.file_path + '] ';
        } else {
            messageInput.value += ' [文件:' + data.file_name + ':' + data.file_path + '] ';
        }
        messageInput.focus();
    }
};

// 消息解析工具
var KChatMessage = {
    parseMessage: function(messageText) {
        var result = {
            type: 'text',
            file_path: null,
            file_name: null,
            display_text: messageText
        };
        
        if (/^\[图片\]$/.test(messageText)) {
            result.type = 'image';
        } else if (/^\[视频\]$/.test(messageText)) {
            result.type = 'video';
        } else if (/^\[文件:/.test(messageText)) {
            result.type = 'file';
        }
        
        return result;
    },
    
    formatTime: function(dateStr) {
        var date = new Date(dateStr);
        var hours = date.getHours().toString().padStart(2, '0');
        var minutes = date.getMinutes().toString().padStart(2, '0');
        return hours + ':' + minutes;
    },
    
    escapeHtml: function(text) {
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(text));
        return div.innerHTML;
    }
};

// 滚动到底部
function scrollToBottom(elementId) {
    var el = document.getElementById(elementId || 'messages');
    if (el) {
        el.scrollTop = el.scrollHeight;
    }
}
