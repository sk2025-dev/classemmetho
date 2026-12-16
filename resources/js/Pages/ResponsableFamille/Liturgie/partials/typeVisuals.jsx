import { Heart, PartyPopper, Users } from "lucide-react";
import { low } from "./acteFormat";

const svgProps = {
    width: 22,
    height: 22,
    viewBox: "0 0 24 24",
    fill: "none",
    stroke: "currentColor",
    strokeWidth: 2,
    strokeLinecap: "round",
    strokeLinejoin: "round",
};

const ICONES = {
    bapteme: (
        <svg {...svgProps}>
            <path d="M12 2C6 9 4 13 4 16a8 8 0 0016 0c0-3-2-7-8-14z" />
        </svg>
    ),
    premiere_communion: (
        <svg {...svgProps}>
            <path d="M8 3h8l-2 7H10L8 3z" />
            <path d="M10 10a4 4 0 008 0" />
            <line x1="12" y1="14" x2="12" y2="20" />
            <line x1="8" y1="20" x2="16" y2="20" />
        </svg>
    ),
    mariage: (
        <svg {...svgProps}>
            <circle cx="9" cy="13" r="5" />
            <circle cx="15" cy="13" r="5" />
        </svg>
    ),
    naissance: (
        <svg {...svgProps}>
            <circle cx="12" cy="9" r="4" />
            <path d="M4 20c0-4 3.6-7 8-7s8 3 8 7" />
        </svg>
    ),
    deces: (
        <svg {...svgProps}>
            <line x1="12" y1="3" x2="12" y2="21" />
            <line x1="6" y1="8" x2="18" y2="8" />
        </svg>
    ),
    grace: <Heart size={20} />,
    priere: <Users size={20} />,
    generale: <Users size={20} />,
    felicitations: <PartyPopper size={20} />,
};
ICONES.bapteme_premiere_communion = ICONES.bapteme;
ICONES.confirmation = ICONES.premiere_communion;

const ICONE_DEFAUT = (
    <svg {...svgProps}>
        <rect x="4" y="3" width="16" height="18" rx="2" />
        <line x1="8" y1="8" x2="16" y2="8" />
        <line x1="8" y1="12" x2="16" y2="12" />
    </svg>
);

export function typeIcon(type) {
    return ICONES[low(type)] || ICONE_DEFAUT;
}

const TONS = {
    bapteme: "sage",
    premiere_communion: "amber",
    bapteme_premiere_communion: "sage",
    confirmation: "sage",
    mariage: "terra",
    naissance: "amber",
    deces: "terra",
    priere: "violet",
    grace: "amber",
    generale: "violet",
    felicitations: "violet",
};

export function typeTone(type) {
    return TONS[low(type)] || "terra";
}
