import express from "express";
import router from "./router/userRouter.js";
import connectDb from "./db/connectDb.js";
import bodyParser from "body-parser";
import session from "express-session";
import cors from "cors";
import { createServer } from "http";
import { Server } from "socket.io";
import jwt from "jsonwebtoken";
import PrivateMessage from "./model/PrivateMessage.js";

const SECRET = "prajwalchandu123";

const app = express();
const server = createServer(app);
const io = new Server(server, {
  cors: {
    origin: "*",
    methods: ["GET", "POST"],
  },
});

// DB
connectDb();

// MIDDLEWARE
app.use(cors());
app.set("view engine", "ejs");
app.use(express.urlencoded({ extended: true }));
app.use(express.json());
app.use(bodyParser.json());

app.use(
  session({
    secret: "mysecretkey987654",
    resave: false,
    saveUninitialized: false,
    cookie: { maxAge: 1000 * 60 * 60 * 24 },
  })
);

// ROUTES
app.use("/", router);

// GLOBAL VARIABLES
global.activeUsers = {};
global.privateRooms = {};

// Socket.io Online Users Map for better management
const onlineUsers = new Map(); // socketId -> {username, userId, socket, connectedAt}

// Helper function to get current time in consistent format
function getCurrentTime() {
  return new Date().toISOString();
}

// SOCKET.IO WITH JWT AUTHENTICATION
io.on("connection", (socket) => {
  console.log("User connected: " + socket.id);

  // Create initial record with proper date format
  global.activeUsers[socket.id] = {
    socketId: socket.id,
    username: null,
    connectedAt: getCurrentTime(),
  };

  io.emit("active_users", global.activeUsers);
  socket.emit(
    "welcome",
    "Hello! Please register with your username and token."
  );

  // Register user with JWT verification - UPDATED
  socket.on("register_user", (data) => {
    try {
      // Handle both old (string) and new (object) format
      const { token, username } =
        typeof data === "string" ? { token: null, username: data } : data;

      let verifiedUser = null;

      // Verify JWT if provided
      if (token) {
        try {
          verifiedUser = jwt.verify(token, SECRET);
          console.log("User verified via JWT:", verifiedUser.username);
        } catch (error) {
          socket.emit("auth_error", {
            message: "Invalid token. Please login again.",
          });
          console.log("JWT verification failed for socket:", socket.id);
          return;
        }
      }

      const userUsername = username || verifiedUser?.username || socket.id;

      // Update global activeUsers with proper date format
      global.activeUsers[socket.id] = {
        socketId: socket.id,
        username: userUsername,
        connectedAt: getCurrentTime(),
        userId: verifiedUser?.id,
      };

      // Update onlineUsers Map
      onlineUsers.set(socket.id, {
        username: userUsername,
        userId: verifiedUser?.id || socket.id,
        socket: socket,
        connectedAt: getCurrentTime(),
      });

      io.emit("active_users", global.activeUsers);
      socket.emit("welcome", `Welcome ${userUsername}! You are now connected.`);
      console.log(`User ${userUsername} registered with socket ${socket.id}`);
    } catch (error) {
      console.error("Registration error:", error);
      socket.emit("error", { message: "Registration failed" });
    }
  });

  // Handle public chat message
  socket.on("send_message", (payload) => {
    console.log("public message:", payload);
    io.emit("receive_message", payload);
  });

  // Handle private message - UPDATED to save to database
  socket.on("send_private_message", async (payload) => {
    try {
      const { toSocketId, message, fromUser } = payload;

      // Get sender info
      const sender = onlineUsers.get(socket.id);
      if (!sender) {
        socket.emit("private_message_error", {
          error: "You are not registered. Please register first.",
        });
        return;
      }

      console.log(
        "private message from",
        sender.username,
        "to",
        toSocketId,
        ":",
        message
      );

      // Check if recipient is online
      const recipient = onlineUsers.get(toSocketId);
      if (!recipient) {
        socket.emit("private_message_error", {
          error: "User is not online or not found",
          toSocketId: toSocketId,
        });
        return;
      }

      // Don't allow self-messaging
      if (toSocketId === socket.id) {
        socket.emit("private_message_error", {
          error: "Cannot send message to yourself",
        });
        return;
      }

      // Save message to database
      await PrivateMessage.create({
        sender: sender.username,
        receiver: recipient.username,
        message: message,
      });

      // Send to recipient
      recipient.socket.emit("receive_private_message", {
        fromUser: sender.username,
        fromSocketId: socket.id,
        message: message,
        timestamp: getCurrentTime(),
      });

      // Send confirmation back to sender
      socket.emit("private_message_sent", {
        toUser: recipient.username,
        toSocketId: toSocketId,
        message: message,
        timestamp: getCurrentTime(),
      });

      console.log(
        `Private message delivered from ${sender.username} to ${recipient.username}`
      );
    } catch (error) {
      console.error("Private message error:", error);
      socket.emit("private_message_error", {
        error: "Failed to send message",
      });
    }
  });

  // Load previous messages when starting private chat
  socket.on("load_previous_messages", async (data) => {
    try {
      const { user1, user2 } = data;

      const messages = await PrivateMessage.find({
        $or: [
          { sender: user1, receiver: user2 },
          { sender: user2, receiver: user1 },
        ],
      })
        .sort({ timestamp: 1 })
        .limit(100);

      socket.emit("previous_messages", {
        messages: messages,
        withUser: user2,
      });
    } catch (error) {
      console.error("Error loading messages:", error);
    }
  });

  // Create private room between two users
  socket.on("create_private_chat", (targetSocketId) => {
    const sender = onlineUsers.get(socket.id);
    const target = onlineUsers.get(targetSocketId);

    if (!sender) {
      socket.emit("error", { message: "You are not registered" });
      return;
    }

    if (!target) {
      socket.emit("error", { message: "Target user not found" });
      return;
    }

    const roomName = [socket.id, targetSocketId].sort().join("_");

    // Join both users to the room
    socket.join(roomName);
    target.socket.join(roomName);

    // Store room info
    global.privateRooms[roomName] = {
      users: [socket.id, targetSocketId],
      created: getCurrentTime(),
    };

    // Notify target user
    target.socket.emit("private_chat_invitation", {
      fromUser: sender.username,
      fromSocketId: socket.id,
      roomName: roomName,
    });

    // Confirm to sender
    socket.emit("private_chat_created", {
      roomName: roomName,
      withUser: target.username,
    });

    console.log(
      `Private chat created between ${sender.username} and ${target.username}`
    );
  });

  // Handle private room messages
  socket.on("send_room_message", (payload) => {
    const { roomName, message, fromUser } = payload;
    const sender = onlineUsers.get(socket.id);

    if (!sender) {
      socket.emit("error", { message: "You are not registered" });
      return;
    }

    io.to(roomName).emit("receive_room_message", {
      fromUser: sender.username,
      message: message,
      timestamp: getCurrentTime(),
      roomName: roomName,
    });
  });

  // Get online users list
  socket.on("get_online_users", () => {
    socket.emit("active_users", global.activeUsers);
  });

  // Handle disconnect - IMPROVED
  socket.on("disconnect", () => {
    const user = onlineUsers.get(socket.id);
    if (user) {
      console.log(`User ${user.username} disconnected: ${socket.id}`);
    } else {
      console.log("Unknown user disconnected: " + socket.id);
    }

    // Clean up both data structures
    onlineUsers.delete(socket.id);
    delete global.activeUsers[socket.id];

    // Clean up private rooms
    Object.keys(global.privateRooms).forEach((roomName) => {
      const room = global.privateRooms[roomName];
      if (room.users.includes(socket.id)) {
        // Notify other user in the room
        room.users.forEach((userSocketId) => {
          if (userSocketId !== socket.id && onlineUsers.has(userSocketId)) {
            onlineUsers.get(userSocketId).socket.emit("user_left_room", {
              roomName: roomName,
              username: user?.username || "Unknown user",
            });
          }
        });
        delete global.privateRooms[roomName];
      }
    });

    io.emit("active_users", global.activeUsers);
    console.log("Active users count:", Object.keys(global.activeUsers).length);
  });

  // Get users you've chatted with - SUPER SIMPLE VERSION
  socket.on("get_chat_history_users", async (data) => {
    try {
      const { username } = data;

      // Get all messages
      const allMessages = await PrivateMessage.find({
        $or: [{ sender: username }, { receiver: username }],
      });

      // Find unique users
      const uniqueUsers = new Set();

      allMessages.forEach((msg) => {
        const otherUser = msg.sender === username ? msg.receiver : msg.sender;
        uniqueUsers.add(otherUser);
      });

      // Check who's online
      const onlineUsernames = new Set();
      onlineUsers.forEach((user) => {
        onlineUsernames.add(user.username);
      });

      // Build simple result
      const usersWithStatus = Array.from(uniqueUsers).map((otherUser) => ({
        username: otherUser,
        is_online: onlineUsernames.has(otherUser),
      }));

      socket.emit("chat_history_users", {
        success: true,
        users: usersWithStatus,
      });
    } catch (error) {
      console.error("Error:", error);
      socket.emit("chat_history_users", {
        success: false,
        error: error.message,
      });
    }
  });

  // Handle connection errors
  socket.on("error", (error) => {
    console.error("Socket error:", error);
  });
});

// Sync global.activeUsers with onlineUsers Map periodically
setInterval(() => {
  const usersObj = {};
  onlineUsers.forEach((user, socketId) => {
    usersObj[socketId] = {
      username: user.username,
      socketId: socketId,
      connectedAt: user.connectedAt,
      userId: user.userId,
    };
  });
  global.activeUsers = usersObj;
}, 2000);

// Health check endpoint
app.get("/health", (req, res) => {
  res.json({
    status: "OK",
    activeUsers: Object.keys(global.activeUsers).length,
    timestamp: getCurrentTime(),
  });
});

// Dashboard endpoint - return active users with formatted times
app.get("/dashboard", (req, res) => {
  try {
    const formattedUsers = {};
    Object.keys(global.activeUsers).forEach((socketId) => {
      const user = global.activeUsers[socketId];
      formattedUsers[socketId] = {
        ...user,
        // Format the time for the dashboard
        connectedAt: formatTime(user.connectedAt),
      };
    });

    res.json({
      success: true,
      activeUsers: formattedUsers,
      message: "Dashboard data",
    });
  } catch (error) {
    console.error("Dashboard error:", error);
    res.status(500).json({
      success: false,
      message: "Server error",
    });
  }
});

// Helper function to format time consistently
function formatTime(date) {
  if (!date) return "Recently";

  try {
    if (typeof date === "string") {
      date = new Date(date);
    }

    if (date instanceof Date && !isNaN(date.getTime())) {
      return date.toLocaleTimeString("en-US", {
        hour: "2-digit",
        minute: "2-digit",
        hour12: true,
      });
    }
  } catch (e) {
    console.log("Date formatting error:", e);
  }

  return "Recently";
}

server.listen(4444, "0.0.0.0", () => {
  console.log("Server + Socket.IO running on port 4444");
});
