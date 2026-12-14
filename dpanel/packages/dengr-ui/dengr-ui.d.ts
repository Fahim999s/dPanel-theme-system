export interface DService {
    name: string;
    url: string;
    key?: string;
    description?: string | null;
    /** A built-in icon name. Ignored when `logo` is set. */
    icon?: string | null;
    /** Image URL for the tile. */
    logo?: string | null;
    /** Any CSS colour. */
    color?: string | null;
}
export const services: DService[];
export const icons: Record<string, string>;

interface DengrServicesElement extends HTMLElement {
    services: DService[] | null;
}
interface DengrAppsElement extends DengrServicesElement {
    open(): void;
    close(): void;
}
declare global {
    interface HTMLElementTagNameMap {
        'dengr-apps': DengrAppsElement;
        'dengr-services': DengrServicesElement;
        'dengr-signin': HTMLElement;
    }
}
