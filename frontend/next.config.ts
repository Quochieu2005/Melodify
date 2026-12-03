import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  turbopack: {
    // The frontend has its own lockfile and should be treated as the app root.
    root: process.cwd(),
  },
  experimental: {
    // Set by "next upgrade --agent=security": lets coding agents prepare security upgrades.
    agentUpgrade: "security",
  },
};

export default nextConfig;
