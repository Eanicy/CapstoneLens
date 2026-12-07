import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'scripts'))
from evidence_compression import sentences, select


class CompressionTest(unittest.TestCase):
    def test_late_evidence_and_original_offsets(self):
        text = ('General background about agriculture. ' * 25
                + 'Mobile classification requires an internet connection.')
        spans = sentences(text)
        scores = [[0.05, 0.05] for _ in spans]
        scores[-1] = [0.9, 0.8]
        result = select(text, spans, ['methodology', 'research_gaps'], scores, 80)
        self.assertEqual('Mobile classification requires an internet connection.', result['excerpt'])
        self.assertGreater(result['spans'][0]['start'], 600)
        for span in result['spans']:
            self.assertEqual(span['text'], text[span['start']:span['end']])

    def test_qualifier_is_not_separated_from_claim(self):
        text = 'The classifier improved accuracy. However, testing used controlled lighting.'
        spans = sentences(text)
        result = select(text, spans, ['methodology'], [[0.9], [0.1]], 100)
        self.assertEqual(text, result['excerpt'])
        self.assertEqual('fallback', select(text, spans, ['methodology'], [[0.9], [0.1]], 40)['status'])

    def test_antecedent_chain_is_atomic(self):
        text = 'We use a mobile model. This improves speed. It requires internet access.'
        spans = sentences(text)
        result = select(text, spans, ['research_gaps'], [[0.1], [0.2], [0.9]], 100)
        self.assertEqual(text, result['excerpt'])

    def test_field_coverage_prefers_distinct_evidence(self):
        text = 'Mobile models classify crops. Mobile models classify crops accurately. Rural deployment needs connectivity.'
        spans = sentences(text)
        result = select(text, spans, ['methodology', 'target_users'], [[0.9, 0.1], [0.89, 0.1], [0.1, 0.8]], 70)
        self.assertIn('Rural deployment', result['excerpt'])
        self.assertNotIn('accurately', result['excerpt'])

    def test_unicode_bytes_and_abbreviations(self):
        text = 'Dr. Li uses version 2.5 for café classification. Results need validation.'
        spans = sentences(text)
        self.assertEqual(2, len(spans))
        result = select(text, spans, ['methodology'], [[0.9], [0.1]], 60)
        self.assertLessEqual(result['output_bytes'], 60)
        self.assertEqual(text[:spans[0]['end']], result['excerpt'])

    def test_empty_and_oversized_input_falls_back(self):
        self.assertEqual('fallback', select('', [], ['title'], [], 100)['status'])
        text = 'x' * 601
        self.assertEqual('fallback', select(text, sentences(text), ['title'], [[0.9]], 600)['status'])


if __name__ == '__main__':
    unittest.main()
