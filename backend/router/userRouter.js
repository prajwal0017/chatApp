import express from "express";
import { register, login, dashboard, logout, verifyToken } from "../controller/userController.js";

const router = express.Router();

// Public routes
router.post("/register", register);
router.post("/login", login);

// Protected routes (require JWT)
router.get("/dashboard", verifyToken, dashboard);
router.post("/logout", verifyToken, logout);

export default router;