# 🍽️ SeVa - Food Waste Management System

<div align="center">

![Version](https://img.shields.io/badge/version-1.0.0-green.svg)
![PHP](https://img.shields.io/badge/PHP-7.4%2B-blue.svg)
![MySQL](https://img.shields.io/badge/MySQL-5.7%2B-orange.svg)
![License](https://img.shields.io/badge/license-MIT-green.svg)
![PRs Welcome](https://img.shields.io/badge/PRs-welcome-brightgreen.svg)

**Seva Vanam - Bridging Food Donors, NGOs, and Delivery Partners**

[Features](#features) • [Tech Stack](#tech-stack) • [Installation](#installation) • [Usage](#usage) • [Algorithms](#algorithms) • [Screenshots](#screenshots) • [Contributing](#contributing)

</div>

---

## 📌 Overview

**SeVa** (Seva Vanam) is a comprehensive digital platform designed to tackle the global food waste crisis by connecting food donors with NGOs and delivery personnel. According to the FAO, approximately **one-third of all food produced globally** is wasted annually. SeVa addresses this issue by providing an efficient, technology-driven solution for food redistribution.

The platform features **three intelligent assignment algorithms** (Greedy, Hungarian, Min-Cost Max-Flow) for optimal NGO allocation, a **Deep Reinforcement Learning (DRL) based dynamic pricing model**, real-time location tracking, automated notifications, and comprehensive analytics dashboards.

---

## ✨ Features

### 👤 Donor Module
- Register and manage donor profile
- Submit food donations with details (food type, quantity, pickup address)
- Interactive map to select pickup location
- Find nearby NGOs using location-based search
- Track donation status in real-time
- View donation history
- Rate and review delivery experience
- Receive notifications about donation status

### 🏢 NGO Module
- Register with organization details and location
- Browse available donations in the area
- Accept donations that match their requirements
- Track assigned deliveries
- View delivery history and completed donations
- Communicate with donors and delivery personnel
- Provide feedback on delivery quality

### 🚚 Delivery Personnel Module
- Register as a delivery partner with vehicle details
- View assigned deliveries
- Update delivery status (pending → in_transit → delivered)
- Track earnings per delivery
- View delivery history and total earnings
- Communicate with NGOs and donors

### 👨‍💼 Admin Module
- Centralized dashboard with platform overview
- Manage all users (donors, NGOs, delivery personnel)
- Assign delivery partners to accepted donations
- Monitor all donations and deliveries
- Generate reports and analytics
- View algorithm performance metrics
- Manage system settings

### ⚙️ Smart Features
- **Three Assignment Algorithms** for NGO selection
- **DRL-based Dynamic Pricing** for fair delivery charges
- **Real-time GPS Location Tracking** with Leaflet maps
- **Automated Notification System** for all stakeholders
- **Feedback and Rating Mechanism** for quality assurance
- **Analytics Dashboard** with charts and statistics

---

## 🛠️ Tech Stack

| Category | Technologies |
|----------|--------------|
| **Frontend** | HTML5, CSS3, JavaScript, Leaflet.js, Chart.js |
| **Backend** | PHP 7.4+ |
| **Database** | MySQL 5.7+ |
| **Maps** | Leaflet.js with OpenStreetMap |
| **Charts** | Chart.js |
| **Icons** | Font Awesome 6 |
| **Server** | Apache / XAMPP / WAMP |

---

## 🧮 Algorithms Implemented

### 1. Greedy + Matching Algorithm
- **Time Complexity:** O(n log n)
- **Throughput:** ~1000 assignments/sec
- **Best For:** Real-time applications, large datasets
- **Approach:** Assigns nearest available NGO to each donation

### 2. Hungarian Algorithm
- **Time Complexity:** O(n³)
- **Throughput:** ~500 assignments/sec
- **Best For:** Optimal matching, smaller datasets
- **Approach:** Minimizes total distance cost globally

### 3. Min-Cost Max-Flow Algorithm
- **Time Complexity:** O(F × E log V)
- **Throughput:** ~100 assignments/sec
- **Best For:** Complex constraints, multi-factor optimization
- **Approach:** Considers distance, capacity, and priority

### 📊 Algorithm Comparison Dashboard

The system includes an interactive comparison dashboard where donors can:
- See which algorithm gives the closest NGO
- Compare execution time, throughput, and latency
- View performance metrics with charts
- Select the best NGO based on algorithm recommendation

---

## 💰 Dynamic Pricing Model

Based on Deep Reinforcement Learning principles from the paper *"Dynamic Pricing for Multi-Modal Meal Delivery"*:

| Zone | Value of Time (₹/min) | Price Range |
|------|----------------------|-------------|
| Downtown | ₹5.0 | Higher pricing |
| Inner Ring | ₹1.2 | Medium pricing |
| Suburban | ₹0.8 | Lower pricing |

**Formula:** `p = max(G_bar - VoT × time, operational_cost × time)`

---

## 📁 Project Structure
