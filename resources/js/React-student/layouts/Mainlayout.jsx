import React, { useEffect } from 'react';
import { Header } from './Header';
import { Outlet } from "react-router-dom";

// Fetch the code for the pages most students open next while the browser is idle.
const warmUp = () => {
  import("../pages/LiveClasses");
  import("../pages/LiveClassesBatch");
  import("../pages/Wallet");
  import("../pages/Profile");
};

const MainLayout = ({ user }) => {
  useEffect(() => {
    const timer = setTimeout(warmUp, 2000);
    return () => clearTimeout(timer);
  }, []);

  return (
    <div className="app-container">

      <Header username={user} />

      <div className="content-wrapper" style={{ display: 'flex' }}>
        <main className="w-full min-w-0 max-w-7xl mx-auto px-4 py-6 sm:px-6">
          <Outlet />
        </main>
      </div>

    </div>
  );
};

export default MainLayout;