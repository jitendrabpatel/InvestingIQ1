<?php

namespace App\Services\Insights;

class MarketHeadlineRules
{
    private const EQUITIES = '(?:nifty(?: 50)?|sensex|s&p 500|nasdaq|dow(?: jones)?|nikkei|hang seng|stoxx|ftse|dax|stocks|shares|equities|stock markets?|wall street|global markets|asian markets|european markets|indian markets)';

    private const MOVEMENT = '/\\b'.self::EQUITIES.'\\b(?:\\s+(?:index|futures?|today|also|again|sharply|broadly|open(?:s|ed)?|clos(?:e|es|ed)|end(?:s|ed)?|finish(?:es|ed)?|trad(?:e|es|ed)|turn(?:s|ed)?|extend(?:s|ed)?|are|is|in|the|a|to|hit(?:s)?|at)){0,4}\\s+';

    private const PRESSURE = [
        'Equity decline' => self::MOVEMENT.'(falls?|fell|slips?|drops?|tumbles?|crash(es)?|plunges?|slides?|sinks?|loses?|lower|down|red|slumps?|losses)\b/i',
        'Selling pressure' => '/\b(sell[- ]?off|panic selling|risk[- ]off|capital flight|fii outflows?|foreign outflows?)\b/i',
        'Tighter financing' => '/\b(rate hikes?|raises? (interest )?rates|yields? (surge|jump|spike)s?)\b/i',
        'Inflation pressure' => '/\binflation (rises|accelerates|surges|jumps|heats up)\b/i',
        'Energy supply pressure' => '/\b(oil|brent|crude)( prices?)? (surge|spike|jump|soar)s?\b|\bsupply disruptions?\b/i',
        'Trade or geopolitical tension' => '/\b(trade war|tariff hikes?|new tariffs|conflict escalates|war escalates)\b/i',
        'Currency weakness' => '/\brupee (falls|slides|weakens|hits (a )?record low)\b/i',
    ];

    private const SUPPORT = [
        'Equity gains' => self::MOVEMENT.'(rises?|rose|risen|gains?|climbs?|advances?|rall(y|ies)|rebounds?|surges?|jumps?|higher|up|green|record highs?)\b/i',
        'Buying interest' => '/\b(risk[- ]on|fii inflows?|foreign inflows?|broad[- ]based rally)\b/i',
        'Easing policy' => '/\b(rate cuts?|cuts? (interest )?rates|eases monetary policy)\b/i',
        'Inflation easing' => '/\binflation (eases|falls|cools|slows)\b/i',
        'Easing tensions' => '/\b(ceasefire agreed|trade truce|tariffs lifted|trade tensions ease)\b/i',
        'Currency strength' => '/\brupee (rises|gains|strengthens)\b/i',
    ];

    /** @return array{tone: string, reason: string} */
    public function classify(string $headline): array
    {
        if (preg_match('/\?|\b(may|might|could|unlikely|denies|not|no|rules? out|fears? (ease|fade)|expected to)\b/i', $headline)) {
            return ['tone' => 'unclear', 'reason' => 'Uncertain or qualified wording'];
        }

        $matched = static fn (string $pattern): bool => preg_match($pattern, $headline) === 1;
        $negative = array_filter(self::PRESSURE, $matched);
        $positive = array_filter(self::SUPPORT, $matched);

        return [
            'tone' => match (true) {
                $negative && $positive => 'mixed',
                (bool) $negative => 'negative',
                (bool) $positive => 'positive',
                default => 'unclear',
            },
            'reason' => implode(' · ', array_keys($negative + $positive)) ?: 'No clear market direction',
        ];
    }
}
