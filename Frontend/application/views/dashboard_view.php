<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8" />
  <title>Chat Dashboard</title>
  <link rel="stylesheet" href="<?php echo base_url('assets/dashboard.css'); ?>">
</head>
<body>
  <div class="container">
    <!-- Header Section -->
    <header>
      <div>
        <h1>Welcome, <span class="user-badge"><?= htmlspecialchars($user ?? 'Guest') ?></span></h1>
      </div>
      <div>
        <div class="small">You: <strong><?= htmlspecialchars($user ?? 'Guest') ?></strong></div>
        <form action="<?php echo site_url('auth/logout'); ?>" method="post" style="display: inline;">
          <button type="submit" class="logout-btn">Logout</button>
        </form>
      </div>
    </header>

    <!-- Main Content Area -->
    <div class="flex">
      
      <!-- Users Panel -->
      <div class="panel">
        <h2>Users</h2>
        
        <!-- Users Tabs -->
        <div class="users-tabs">
          <div class="users-tab active" data-tab="online">Online</div>
          <div class="users-tab" data-tab="history">Chat History</div>
        </div>

        <!-- Online Users -->
        <div id="onlineUsers" class="users-tab-content">
          <ul id="usersList">
            <?php if (!empty($activeUsers) && is_array($activeUsers)): ?>
              <?php 
              $currentUser = $user ?? '';
              $otherUsersCount = 0;
              foreach ($activeUsers as $socketId => $info): 
                  $displayName = isset($info['username']) && $info['username'] ? htmlspecialchars($info['username']) : htmlspecialchars($socketId);
                  // Skip current user in the list
                  if ($displayName === $currentUser) continue;
                  $otherUsersCount++;
              ?>
                  <li class="user-item" data-socket="<?= htmlspecialchars($socketId) ?>" data-username="<?= htmlspecialchars($displayName) ?>">
                      <span class="user-online"></span>
                      <strong><?= $displayName ?></strong>
                  </li>
              <?php endforeach; ?>
              <?php if ($otherUsersCount === 0): ?>
                  <li>No other users online</li>
              <?php endif; ?>
            <?php else: ?>
              <li>No users online</li>
            <?php endif; ?>
          </ul>
        </div>

        <!-- Chat History Users -->
        <div id="historyUsers" class="users-tab-content" style="display: none;">
          <ul id="chatHistoryList">
            <!-- Chat history will be loaded here -->
          </ul>
        </div>
      </div>

      <!-- Chat Panel -->
      <div class="panel chat-panel">
        <!-- Chat Tabs -->
        <div class="chat-tabs">
          <div class="chat-tab active" data-tab="public">Public Chat</div>
          <div class="chat-tab" data-tab="private">Private Chat</div>
        </div>

        <!-- Chat Container for both public and private -->
        <div class="chat-container">
          <!-- Public Chat Section -->
          <div id="publicChat" class="chat-tab-content">
            <div class="chat-area">
              <h2>Public Chat</h2>
              <div class="chat">
                <ul id="chatBox"></ul>
              </div>
            </div>
            <div class="inputRow">
              <form id="chatForm">
                <input id="msgInput" type="text" placeholder="Type your message..." />
                <button type="submit">Send</button>
              </form>
            </div>
          </div>

          <!-- Private Chat Section -->
          <div id="privateChat" class="chat-tab-content" style="display: none;">
            <div class="chat-area">
              <h2>Private Chat with: <span id="privateChatWith">Select a user</span></h2>
              <div class="private-chat-window">
                <div id="privateChatBox" class="private-chat-messages"></div>
              </div>
            </div>
            <div class="inputRow">
              <form id="privateChatForm">
                <input id="privateMsgInput" type="text" placeholder="Type private message..." />
                <button type="submit">Send Private</button>
              </form>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Socket.IO Library -->
  <script src="http://10.10.15.140:4444/socket.io/socket.io.js"></script>
  
  <script>
    // ===============================
    // INITIALIZATION & CONFIGURATION
    // ===============================
    
    // Socket connection
    const socket = io("http://10.10.15.140:4444");
    
    // User data
    const jwtToken = "<?= $this->session->userdata('jwt_token') ?>";
    const myUsername = "<?= htmlspecialchars($user ?? '') ?>";
    
    // Private chat state
    let currentPrivateChat = null;
    let currentPrivateUsername = null;
    let globalActiveUsers = {}; // Store active users globally

    console.log("Connected as:", myUsername);

    // ===============================
    // SOCKET EVENT HANDLERS
    // ===============================

    // When connected to server
    socket.on("connect", () => {
      console.log("Connected to server with ID:", socket.id);
      
      // Authenticate with server
      if (!jwtToken) {
        alert("Authentication error. Please login again.");
        window.location.href = "<?= site_url('auth/login') ?>";
        return;
      }
      
      socket.emit("register_user", {
        token: jwtToken,
        username: myUsername
      });

      // Load chat history users
      loadChatHistoryUsers();
    });

    // Handle authentication errors
    socket.on("auth_error", (data) => {
      alert("Authentication failed: " + data.message);
      window.location.href = "<?= site_url('auth/login') ?>";
    });

    // Update online users list
    socket.on("active_users", (users) => {
      globalActiveUsers = users; // Store globally
      updateUsersList(users);
      // Also refresh chat history to update online status
      loadChatHistoryUsers();
    });

    // Receive chat history users
    socket.on("chat_history_users", (data) => {
      if (data.success && data.users) {
        updateChatHistoryList(data.users);
      }
    });

    // Receive public messages
    socket.on("receive_message", (data) => {
      addPublicMessage(data.user, data.message);
    });

    // Receive private messages
    socket.on("receive_private_message", (data) => {
      addPrivateMessage(data.fromUser, data.message, false);
      
      // Refresh chat history to update last message
      loadChatHistoryUsers();
      
      // Notify if not on private chat tab
      if (!document.querySelector('.chat-tab[data-tab="private"]').classList.contains('active')) {
        alert(`New private message from ${data.fromUser}`);
      }
    });

    // Receive previous messages
    socket.on("previous_messages", (data) => {
      const privateChatBox = document.getElementById('privateChatBox');
      privateChatBox.innerHTML = '';
      
      if (data.messages && data.messages.length > 0) {
        data.messages.forEach(msg => {
          const isMyMessage = msg.sender === myUsername;
          addPrivateMessage(msg.sender, msg.message, isMyMessage);
        });
      } else {
        const welcomeMsg = document.createElement('div');
        welcomeMsg.className = 'message-private system-message';
        welcomeMsg.textContent = `Started new chat with ${data.withUser}`;
        privateChatBox.appendChild(welcomeMsg);
      }
    });

    // Handle connection errors
    socket.on("connect_error", (error) => {
      console.error("Connection Error:", error);
      alert("Connection error. Please check your internet connection.");
    });

    // ===============================
    // UI UPDATE FUNCTIONS
    // ===============================

    // Update the online users list
    function updateUsersList(users) {
      const usersList = document.getElementById("usersList");
      if (!usersList) return;

      usersList.innerHTML = "";
      const userKeys = Object.keys(users || {});
      
      // Filter out current user
      const otherUsers = userKeys.filter(socketId => {
        const userInfo = users[socketId] || {};
        const displayName = userInfo.username || socketId;
        return displayName !== myUsername;
      });

      // Display "no users" message if empty
      if (otherUsers.length === 0) {
        usersList.innerHTML = "<li>No other users online</li>";
        return;
      }

      // Create list items for each user
      otherUsers.forEach(socketId => {
        const userInfo = users[socketId] || {};
        const displayName = userInfo.username || socketId;

        const listItem = document.createElement("li");
        listItem.className = "user-item";
        listItem.setAttribute("data-socket", socketId);
        listItem.setAttribute("data-username", displayName);
        listItem.innerHTML = `
          <span class="user-online"></span>
          <strong>${escapeHtml(displayName)}</strong>
        `;
        
        // Make user clickable for private chat
        listItem.addEventListener('click', () => {
          startPrivateChat(socketId, displayName);
        });
        
        usersList.appendChild(listItem);
      });
    }

    // Update chat history list
    function updateChatHistoryList(users) {
      const chatHistoryList = document.getElementById("chatHistoryList");
      if (!chatHistoryList) return;

      chatHistoryList.innerHTML = "";

      if (users.length === 0) {
        chatHistoryList.innerHTML = "<li>No chat history yet</li>";
        return;
      }

      users.forEach(user => {
        const listItem = document.createElement("li");
        listItem.className = "chat-history-user";
        listItem.setAttribute("data-username", user.username);
        
        const statusClass = user.is_online ? "user-online" : "user-offline";
        const lastMessage = user.last_message ? user.last_message.substring(0, 30) + (user.last_message.length > 30 ? '...' : '') : '';
        
        listItem.innerHTML = `
          <div class="user-info">
            <div>
              <span class="${statusClass}"></span>
              <strong>${escapeHtml(user.username)}</strong>
              ${user.unread_count > 0 ? `<span class="unread-badge">${user.unread_count}</span>` : ''}
            </div>
            ${lastMessage ? `<div class="last-message">${escapeHtml(lastMessage)}</div>` : ''}
          </div>
        `;
        
        // Make user clickable for private chat
        listItem.addEventListener('click', () => {
          // For offline users, we can't start real-time chat but can view history
          if (user.is_online) {
            // Find their socket ID from active users
            const activeUsers = Object.keys(globalActiveUsers || {});
            let targetSocket = null;
            
            for (const socketId in globalActiveUsers) {
              const userInfo = globalActiveUsers[socketId];
              if (userInfo && userInfo.username === user.username) {
                targetSocket = socketId;
                break;
              }
            }
            
            if (targetSocket) {
              startPrivateChat(targetSocket, user.username);
            } else {
              alert(`${user.username} is no longer online`);
              // Refresh the list
              loadChatHistoryUsers();
            }
          } else {
            // For offline users, just load the conversation history
            loadOfflineUserChat(user.username);
          }
        });
        
        chatHistoryList.appendChild(listItem);
      });
    }

    // Load chat history users
    function loadChatHistoryUsers() {
      socket.emit("get_chat_history_users", {
        username: myUsername
      });
    }

    // Load offline user chat
    function loadOfflineUserChat(username) {
      currentPrivateChat = null;
      currentPrivateUsername = username;
      
      // Update UI
      document.getElementById('privateChatWith').textContent = username + " (offline)";
      switchToTab('private');
      
      // Clear chat (no loading message)
      const privateChatBox = document.getElementById('privateChatBox');
      privateChatBox.innerHTML = '';
      
      // Load previous messages from database
      socket.emit("load_previous_messages", {
        user1: myUsername,
        user2: username
      });
    }

    // Add message to public chat
    function addPublicMessage(user, message) {
      const chatBox = document.getElementById("chatBox");
      const messageElement = document.createElement("li");
      messageElement.innerHTML = `<strong>${escapeHtml(user)}:</strong> ${escapeHtml(message)}`;
      chatBox.appendChild(messageElement);
      scrollToBottom(chatBox);
    }

    // Add message to private chat
    function addPrivateMessage(user, message, isMyMessage = false) {
      const privateChatBox = document.getElementById('privateChatBox');
      const messageElement = document.createElement('div');
      messageElement.className = isMyMessage ? 'message-private my-message' : 'message-private';
      messageElement.innerHTML = `<strong>${escapeHtml(user)}:</strong> ${escapeHtml(message)}`;
      privateChatBox.appendChild(messageElement);
      scrollToBottom(privateChatBox);
    }

    // ===============================
    // CHAT MANAGEMENT FUNCTIONS
    // ===============================

    // Start private chat with selected user
    function startPrivateChat(socketId, username) {
      currentPrivateChat = socketId;
      currentPrivateUsername = username;
      
      // Update UI
      document.getElementById('privateChatWith').textContent = username;
      switchToTab('private');
      
      // Clear chat (no loading message)
      const privateChatBox = document.getElementById('privateChatBox');
      privateChatBox.innerHTML = '';
      
      // Load previous messages from database
      socket.emit("load_previous_messages", {
        user1: myUsername,
        user2: username
      });
    }

    // Switch between users tabs
    function switchUsersTab(tabName) {
      // Update tabs
      document.querySelectorAll('.users-tab').forEach(tab => {
        tab.classList.remove('active');
      });
      document.querySelector(`.users-tab[data-tab="${tabName}"]`).classList.add('active');
      
      // Update content
      document.querySelectorAll('.users-tab-content').forEach(content => {
        content.style.display = 'none';
      });
      document.getElementById(tabName + 'Users').style.display = 'block';
      
      // Load chat history when switching to history tab
      if (tabName === 'history') {
        loadChatHistoryUsers();
      }
    }

    // Switch between chat tabs
    function switchToTab(tabName) {
      // Update tabs
      document.querySelectorAll('.chat-tab').forEach(tab => {
        tab.classList.remove('active');
      });
      document.querySelector(`.chat-tab[data-tab="${tabName}"]`).classList.add('active');
      
      // Update content
      document.querySelectorAll('.chat-tab-content').forEach(content => {
        content.style.display = 'none';
      });
      document.getElementById(tabName + 'Chat').style.display = 'flex';
    }

    // ===============================
    // EVENT LISTENERS
    // ===============================

    // Users tab switching
    document.querySelectorAll('.users-tab').forEach(tab => {
      tab.addEventListener('click', () => {
        switchUsersTab(tab.dataset.tab);
      });
    });

    // Chat tab switching
    document.querySelectorAll('.chat-tab').forEach(tab => {
      tab.addEventListener('click', () => {
        switchToTab(tab.dataset.tab);
      });
    });

    // Public chat form submission
    document.getElementById('chatForm').addEventListener("submit", (e) => {
      e.preventDefault();
      const messageInput = document.getElementById("msgInput");
      const message = messageInput.value.trim();
      
      if (message) {
        socket.emit("send_message", {
          user: myUsername,
          message: message
        });
        messageInput.value = "";
      }
    });

    // Private chat form submission
    document.getElementById('privateChatForm').addEventListener("submit", (e) => {
      e.preventDefault();
      
      if (!currentPrivateChat) {
        alert('Please select a user to chat with first');
        return;
      }

      const messageInput = document.getElementById("privateMsgInput");
      const message = messageInput.value.trim();
      
      if (message) {
        socket.emit("send_private_message", {
          toSocketId: currentPrivateChat,
          message: message,
          fromUser: myUsername
        });
        
        // Show message immediately in private chat
        addPrivateMessage("You", message, true);
        messageInput.value = "";
        
        // Refresh chat history
        setTimeout(() => loadChatHistoryUsers(), 500);
      }
    });

    // ===============================
    // UTILITY FUNCTIONS
    // ===============================

    // Escape HTML to prevent XSS attacks
    function escapeHtml(text) {
      if (!text) return "";
      const div = document.createElement('div');
      div.textContent = text;
      return div.innerHTML;
    }

    // Auto-scroll chat to bottom
    function scrollToBottom(element) {
      if (element) {
        element.scrollTop = element.scrollHeight;
      }
    }

    // ===============================
    // INITIALIZATION
    // ===============================
    
    document.addEventListener('DOMContentLoaded', function() {
      // Ensure public chat is visible by default
      document.getElementById('publicChat').style.display = 'flex';
      
      // Set up auto-scrolling for chat boxes
      setupAutoScroll('chatBox');
      setupAutoScroll('privateChatBox');
    });

    // Set up mutation observer for auto-scrolling
    function setupAutoScroll(elementId) {
      const element = document.getElementById(elementId);
      if (element) {
        const observer = new MutationObserver(() => {
          scrollToBottom(element);
        });
        observer.observe(element, { childList: true });
      }
    }

  </script>
</body>
</html>