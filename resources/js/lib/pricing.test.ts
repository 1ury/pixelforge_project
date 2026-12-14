import { describe, expect, it } from 'vite-plus/test';
import fixture from '../../../tests/Fixtures/estimates.json';
import { estimateCharge } from './pricing';

// The same cases run against the PHP calculator in EstimateParityTest, so the
// price on screen can't drift from the one the server reserves.
describe('estimateCharge', () => {
    it.each(fixture.cases)(
        'matches the server for $quality $size with $references reference(s)',
        ({ prompt, size, quality, references, min, max }) => {
            const estimate = estimateCharge(
                fixture.pricing,
                fixture.markup_percent,
                prompt,
                size,
                quality,
                references,
            );

            expect([estimate.min, estimate.max]).toEqual([min, max]);
        },
    );
});
