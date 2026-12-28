import type { Root } from 'react-dom/client';

/**
 * <insights-figures server='<uuid>' show='people processor memory' day='<the answer of insights.figures as JSON>'>: the state of a server and its figures,
 * for the page of any extension (docs/for-extensions.md). A name the browser does not know is an empty element, so where Insights is missing or older the
 * page simply has nothing there. This is all that is loaded with the panel; the piece itself comes when somebody places it.
 */
const NAME = 'insights-figures';

class Piece extends HTMLElement {
    static observedAttributes = ['server', 'show', 'day'];
    root?: Root;

    connectedCallback() {
        this.draw();
    }
    disconnectedCallback() {
        // Moved, not gone: then it is connected again by now.
        queueMicrotask(() => {
            if (this.isConnected) return;
            this.root?.unmount();
            this.root = undefined;
        });
    }
    attributeChangedCallback() {
        if (this.isConnected) this.draw();
    }
    draw() {
        const day = this.getAttribute('day');
        const nothing = !this.getAttribute('server') || day === 'null';
        this.style.display = nothing ? 'none' : 'block';
        // Its place is kept from the start: what stands below does not jump when it comes.
        if (!nothing && !this.root) this.style.minHeight = '20rem';
        void import('./Figures').then(({ draw }) => this.isConnected && draw(this, !nothing), () => (this.style.display = 'none'));
    }
}

export const place = () => {
    if (!customElements.get(NAME)) customElements.define(NAME, Piece);
};
export type { Piece };
