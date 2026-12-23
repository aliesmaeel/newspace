// Entry point. Kept free of components so hot reload never runs it a second time.
import React, { createElement } from "react";
import { createRoot } from "react-dom/client";
import App from "./app.jsx";

createRoot(document.getElementById("app")).render(createElement(React.StrictMode, null, createElement(App)));
