import '@fontsource-variable/plus-jakarta-sans';
import { ThemeProvider } from '@collabhub/ui';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import './app.css';
import { Gallery } from './gallery/Gallery';

const root = document.getElementById('root');
if (!root) throw new Error('Missing #root');

createRoot(root).render(
  <StrictMode>
    <ThemeProvider>
      <Gallery />
    </ThemeProvider>
  </StrictMode>,
);
