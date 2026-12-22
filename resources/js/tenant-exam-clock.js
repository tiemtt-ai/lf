// The colour of an exam clock (guide mục 10): orange from 10 minutes left, red with "Sắp hết giờ" from 5. A paper or stage
// shorter than 15 minutes turns at two thirds and one third of its own time instead, so it never opens in red.
export const clockLevel = (left, total) => {
    const whole = Number(total) > 0 ? Number(total) : Infinity;
    if (left <= Math.min(300, whole / 3)) return 'warning';
    return left <= Math.min(600, (whole * 2) / 3) ? 'caution' : null;
};
