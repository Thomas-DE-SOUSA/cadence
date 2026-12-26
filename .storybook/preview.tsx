import type { Preview } from '@storybook/react-vite';
import '../resources/css/app.css';

/** Phone first: screens are designed on the owner's iPhone 15 (393 × 852 CSS px). */
const PHONES = {
    iphone15: { name: 'iPhone 15', styles: { width: '393px', height: '852px' }, type: 'mobile' as const },
    iphoneSE: { name: 'iPhone SE (petit écran)', styles: { width: '375px', height: '667px' }, type: 'mobile' as const },
    desktop: { name: 'Ordinateur', styles: { width: '1440px', height: '900px' }, type: 'desktop' as const },
};

const preview: Preview = {
    parameters: {
        layout: 'fullscreen',
        controls: { expanded: true },
        viewport: { options: PHONES },
    },
    initialGlobals: {
        viewport: { value: 'iphone15', isRotated: false },
    },
};

export default preview;
