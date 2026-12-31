<?php

declare(strict_types = 1);

namespace TemplateProvider\CmsImportExport\Model;

/**
 * Decides which existing page or block gets replaced by which entry of an archive, if they are grouped by other store
 * views there. The order of the entries makes no difference.
 */
class Matcher
{
    /**
     * Every existing one that shares a store view with an entry needs an entry of its own. Otherwise two with the same
     * identifier would be left in one store view.
     *
     * @param array<int, list<int>> $wanted IDs of the store views of each entry, no ID twice
     * @param list<ExistingEntry> $existing all with the same identifier
     *
     * @return null|array<int, ExistingEntry> by the key of the entry, null if there are too few entries
     */
    public function match(array $wanted, array $existing): ?array
    {
        usort($existing, static fn (ExistingEntry $one, ExistingEntry $other): int => $one->id <=> $other->id);
        $candidates = [];

        foreach ($existing as $number => $entry) {
            $keys = $this->candidates($entry, $wanted);

            if ([] !== $keys) {
                $candidates[$number] = $keys;
            }
        }

        $numbers = [];

        foreach (array_keys($candidates) as $number) {
            $numbers = $this->assign($number, $candidates, $numbers);

            if (null === $numbers) {
                return null;
            }
        }

        return array_map(static fn (int $number): ExistingEntry => $existing[$number], $numbers);
    }

    /**
     * @param array<int, list<int>> $wanted
     *
     * @return list<int> keys of the entries that share a store view with the existing one, the best first
     */
    private function candidates(ExistingEntry $existing, array $wanted): array
    {
        $ranks = [];

        foreach ($wanted as $key => $storeIds) {
            $shared = array_intersect($storeIds, $existing->storeIds);

            if ([] !== $shared) {
                $ranks[$key] = [-\count($shared), min($shared)];
            }
        }

        asort($ranks);

        return array_keys($ranks);
    }

    /**
     * Takes the best entry that is free. If there is none, the existing ones that took them have to move on to others.
     *
     * @param array<int, list<int>> $candidates
     * @param array<int, int> $numbers the result so far: number of the existing one by the key of the entry
     *
     * @return null|array<int, int> the new result
     */
    private function assign(int $number, array $candidates, array $numbers): ?array
    {
        $visited = [];
        $queue = [[$number, []]];

        while ([] !== $queue) {
            [$current, $changes] = array_shift($queue);

            foreach (array_diff($candidates[$current] ?? [], $visited) as $key) {
                $visited[] = $key;
                $changed = [$key => $current] + $changes;

                if (!isset($numbers[$key])) {
                    return $changed + $numbers;
                }

                $queue[] = [$numbers[$key], $changed];
            }
        }

        return null;
    }
}
