import type { SVGAttributes } from 'react';

/**
 * The ShiftGrid mark from the prototype: a roster card with shift-coloured
 * bars. It carries its own colours, so it reads on light and dark backgrounds.
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            viewBox="0 0 32 32"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
            {...props}
        >
            <rect x="2" y="4" width="28" height="26" rx="6" fill="#fff" />
            <rect x="2" y="4" width="28" height="8" rx="4" fill="#ffc53d" />
            <rect x="7" y="16" width="8" height="4" rx="2" fill="#ff8f6b" />
            <rect x="17" y="16" width="8" height="4" rx="2" fill="#5b3df5" />
            <rect x="7" y="23" width="12" height="4" rx="2" fill="#15161c" />
        </svg>
    );
}
