import { __, _n, sprintf } from '@wordpress/i18n';

const parts = (seconds: number) => {
    const whole = Number.isFinite(seconds) ? Math.max(0, Math.floor(seconds)) : 0;
    return {
        hours: Math.floor(whole / 3600),
        minutes: Math.floor((whole % 3600) / 60),
        seconds: whole % 60,
    };
};

const two = (value: number) => String(value).padStart(2, '0');

/** 4:05 or 1:04:05, as players show it. */
export function clockTime(value: number): string {
    const { hours, minutes, seconds } = parts(value);
    return hours ? `${hours}:${two(minutes)}:${two(seconds)}` : `${minutes}:${two(seconds)}`;
}

/** "1 hour 4 minutes 5 seconds", for people who hear the page. */
export function spokenTime(value: number): string {
    const { hours, minutes, seconds } = parts(value);
    const words: string[] = [];
    if (hours)
        /* translators: %d: number of hours. */
        words.push(sprintf(_n('%d hour', '%d hours', hours, 'free-library'), hours));
    if (minutes)
        /* translators: %d: number of minutes. */
        words.push(sprintf(_n('%d minute', '%d minutes', minutes, 'free-library'), minutes));
    if (seconds || !words.length)
        /* translators: %d: number of seconds. */
        words.push(sprintf(_n('%d second', '%d seconds', seconds, 'free-library'), seconds));
    return words.join(' ');
}

/** "2 h 14 min left": how much of a whole recording is still to come. */
export function timeLeft(value: number): string {
    const { hours, minutes } = parts(value + 59);
    return hours
        ? sprintf(
              /* translators: 1: hours, 2: minutes. Time that is left of a recording. */
              __('%1$d h %2$d min left', 'free-library'),
              hours,
              minutes,
          )
        : sprintf(
              /* translators: %d: minutes. Time that is left of a recording. */
              __('%d min left', 'free-library'),
              minutes,
          );
}

/** "12 h 4 min": how long a whole recording is. */
export function lengthLabel(value: number): string {
    const { hours, minutes } = parts(value + 30);
    return hours
        ? sprintf(
              /* translators: 1: hours, 2: minutes. The length of a recording. */
              __('%1$d h %2$d min', 'free-library'),
              hours,
              minutes,
          )
        : sprintf(
              /* translators: %d: minutes. The length of a recording. */
              __('%d min', 'free-library'),
              Math.max(1, minutes),
          );
}
