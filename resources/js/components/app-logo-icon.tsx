import { SVGAttributes } from 'react';

/** Marca >_ de market29.dev */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            {...props}
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="3"
            strokeLinecap="round"
            strokeLinejoin="round"
            xmlns="http://www.w3.org/2000/svg"
        >
            <path d="M5 6l7 6-7 6" />
            <path d="M13 18h6" />
        </svg>
    );
}
