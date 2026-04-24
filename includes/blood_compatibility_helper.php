<?php

if (!function_exists('blood_compatibility_all_groups')) {
    function blood_compatibility_all_groups()
    {
        return ['O-', 'O+', 'A-', 'A+', 'B-', 'B+', 'AB-', 'AB+'];
    }
}

if (!function_exists('blood_compatibility_parts')) {
    function blood_compatibility_parts($group)
    {
        $group = strtoupper(trim((string) $group));
        $rh = substr($group, -1);
        $abo = substr($group, 0, -1);

        return [$abo, $rh];
    }
}

if (!function_exists('blood_compatibility_is_red_cell_compatible')) {
    function blood_compatibility_is_red_cell_compatible($donorGroup, $recipientGroup)
    {
        [$donorAbo, $donorRh] = blood_compatibility_parts($donorGroup);
        [$recipientAbo, $recipientRh] = blood_compatibility_parts($recipientGroup);

        $aboRecipients = [
            'O' => ['O', 'A', 'B', 'AB'],
            'A' => ['A', 'AB'],
            'B' => ['B', 'AB'],
            'AB' => ['AB'],
        ];

        if (!isset($aboRecipients[$donorAbo])) {
            return false;
        }

        $aboCompatible = in_array($recipientAbo, $aboRecipients[$donorAbo], true);
        $rhCompatible = $donorRh === '-' || $recipientRh === '+';

        return $aboCompatible && $rhCompatible;
    }
}

if (!function_exists('blood_compatibility_match_priority')) {
    function blood_compatibility_match_priority($donorGroup, $recipientGroup)
    {
        $donorGroup = strtoupper(trim((string) $donorGroup));
        $recipientGroup = strtoupper(trim((string) $recipientGroup));

        if ($donorGroup === $recipientGroup) {
            return 0;
        }

        [$donorAbo, $donorRh] = blood_compatibility_parts($donorGroup);
        [$recipientAbo, $recipientRh] = blood_compatibility_parts($recipientGroup);

        if ($donorAbo === $recipientAbo) {
            return 1;
        }

        if ($donorRh === $recipientRh) {
            return 2;
        }

        return 3;
    }
}

if (!function_exists('blood_compatibility_donor_groups_for_recipient')) {
    function blood_compatibility_donor_groups_for_recipient($recipientGroup)
    {
        $recipientGroup = strtoupper(trim((string) $recipientGroup));
        $groupOrder = array_flip(blood_compatibility_all_groups());
        $compatibleGroups = [];

        foreach (blood_compatibility_all_groups() as $donorGroup) {
            if (blood_compatibility_is_red_cell_compatible($donorGroup, $recipientGroup)) {
                $compatibleGroups[] = $donorGroup;
            }
        }

        usort($compatibleGroups, function ($left, $right) use ($recipientGroup, $groupOrder) {
            $priorityCompare = blood_compatibility_match_priority($left, $recipientGroup)
                <=> blood_compatibility_match_priority($right, $recipientGroup);

            if ($priorityCompare !== 0) {
                return $priorityCompare;
            }

            return ($groupOrder[$left] ?? 99) <=> ($groupOrder[$right] ?? 99);
        });

        return $compatibleGroups;
    }
}

if (!function_exists('blood_compatibility_match_tier')) {
    function blood_compatibility_match_tier($donorGroup, $recipientGroup)
    {
        $donorGroup = strtoupper(trim((string) $donorGroup));
        $recipientGroup = strtoupper(trim((string) $recipientGroup));

        if ($donorGroup === $recipientGroup) {
            return 'primary';
        }

        return blood_compatibility_is_red_cell_compatible($donorGroup, $recipientGroup)
            ? 'secondary'
            : 'incompatible';
    }
}
