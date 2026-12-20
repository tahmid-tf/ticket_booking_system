/**
 * Money helpers. All amounts are integers in paisa (1 BDT = 100 paisa),
 * mirroring App\Support\Money on the server.
 */

const BANGLA_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

/** Group an integer string the South Asian way: 1,25,00,000. */
export function groupLakh(digits: string): string {
    if (digits.length <= 3) {
        return digits;
    }

    const lastThree = digits.slice(-3);
    const rest = digits.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',');

    return `${rest},${lastThree}`;
}

export function toBanglaDigits(value: string): string {
    return value.replace(/\d/g, (d) => BANGLA_DIGITS[Number(d)]);
}

export interface FormatMoneyOptions {
    locale?: 'en' | 'bn';
    /** Show paisa decimals. Defaults to only when non-zero. */
    decimals?: boolean;
    symbol?: boolean;
}

/**
 * Split integer paisa into taka and the two-digit remainder before applying local grouping.
 * Hiding decimals drops the remainder without rounding up.
 */
export function formatMoney(paisa: number, options: FormatMoneyOptions = {}): string {
    const { locale = 'en', symbol = true } = options;
    const negative = paisa < 0;
    const abs = Math.abs(Math.trunc(paisa));
    const taka = Math.floor(abs / 100);
    const fraction = abs % 100;
    const showDecimals = options.decimals ?? fraction !== 0;

    let result = groupLakh(String(taka));

    if (showDecimals) {
        result += `.${String(fraction).padStart(2, '0')}`;
    }

    if (locale === 'bn') {
        result = toBanglaDigits(result);
    }

    return `${negative ? '-' : ''}${symbol ? '৳' : ''}${result}`;
}
