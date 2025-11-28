import userModel from "../model/userModel.js";
import bcrypt from "bcryptjs";
import jwt from "jsonwebtoken";
const SECRET = "prajwalchandu123";

// Middleware to verify JWT
export const verifyToken = (req, res, next) => {
  const token = req.headers.authorization?.split(' ')[1]; // Bearer token
  
  if (!token) {
    return res.status(401).json({ success: false, message: "No token provided" });
  }

  try {
    const decoded = jwt.verify(token, SECRET);
    req.user = decoded;
    next();
  } catch (error) {
    return res.status(401).json({ success: false, message: "Invalid token" });
  }
};

// REGISTER
export const register = async (req, resp) => {
  try {
    const { username, password } = req.body;

    const existingUser = await userModel.findOne({ username });
    if (existingUser) {
      return resp.json({
        success: false,
        message: "Username already in use",
      });
    }

    const hashedPassword = await bcrypt.hash(password, 10);
    await userModel.create({ username, password: hashedPassword });

    return resp.json({ success: true, message: "User registered" });
  } catch (error) {
    console.log(error);
    return resp.status(500).json({ success: false, message: "Error registering user" });
  }
};

// Login
export const login = async (req, resp) => {
  try {
    const { username, password } = req.body;

    const user = await userModel.findOne({ username });
    if (!user) return resp.json({ success: false, message: "Wrong username or password" });

    const isMatch = await bcrypt.compare(password, user.password);
    if (!isMatch) return resp.json({ success: false, message: "Wrong username or password" });

    // Generate JWT
    const token = jwt.sign(
      { id: user._id, username: user.username },
      SECRET,
      { expiresIn: "7d" }
    );

    return resp.json({
      success: true,
      message: "Login successful",
      token: token,
      username: user.username,
      userId: user._id
    });

  } catch (err) {
    console.log(err);
    return resp.status(500).json({ success: false, message: "Server error" });
  }
};

// DASHBOARD (Protected with JWT)
export const dashboard = async (req, resp) => {
  try {
    // Verify token is already done by middleware
    return resp.json({
      success: true,
      loggedIn: true,
      user: req.user, // from verified token
      activeUsers: global.activeUsers || {},
      message: "Dashboard data",
    });
  } catch (error) {
    console.log(error);
    return resp.status(500).json({ success: false, message: "Server error" });
  }
};

// LOGOUT
export const logout = async (req, resp) => {
  try {
    // For JWT, we can't destroy token on server side, just remove from client
    return resp.json({
      success: true,
      message: "Logged out successfully",
    });
  } catch (error) {
    console.log(error);
    return resp.status(500).json({ success: false, message: "Error logging out" });
  }
};