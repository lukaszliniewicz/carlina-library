import { isRecord as record } from '../../utils/records';
interface ItemManagement {
    readonly edit: boolean;
    readonly delete: boolean;
    readonly share: boolean;
    readonly highlight: boolean;
    readonly unavailable: boolean;
}
const unavailable: ItemManagement = Object.freeze({
    edit: false,
    delete: false,
    share: false,
    highlight: false,
    unavailable: true,
});

/** Native item presentation only; every command still reauthorizes on the server. */
export function readItemManagement(value: unknown): ItemManagement {
    if (!record(value) || !record(value.capabilities)) return unavailable;
    const capabilities = value.capabilities;
    if (
        typeof capabilities.edit !== 'boolean' ||
        typeof capabilities.delete !== 'boolean' ||
        typeof capabilities.share !== 'boolean' ||
        (capabilities.highlight !== undefined && typeof capabilities.highlight !== 'boolean')
    )
        return unavailable;
    return Object.freeze({
        edit: capabilities.edit,
        delete: capabilities.delete,
        share: capabilities.share,
        highlight: capabilities.highlight === true,
        unavailable: false,
    });
}
