<?php

declare(strict_types=1);

namespace SymconSolakonONE;

/**
 * Darstellungen der Statusvariablen (IP-Symcon ab 9.1).
 *
 * Wo IP-Symcon eine passende Vorlage mitbringt (Leistung, Spannung, Strom,
 * Frequenz, Batterie, Prozent, Fehler), verweist die Variable darauf, statt
 * Einheit, Nachkommastellen und Icon selbst festzulegen (pVorlage). Aendert
 * IP-Symcon eine Vorlage, zieht die Variable mit. Alles andere bekommt eine
 * eigene Darstellung (pWert, pAufz, pBool, pText, pZeit, pDauer).
 *
 * Seit 9.1 prueft IP-Symcon die Parameter streng: Ein unbekannter Schluessel
 * oder ein falscher Typ ist ein Fehler, und die ganze Instanz wird beim
 * Start nicht angelegt. Zwei Dinge prueft IP-Symcon nicht und zeigt dann
 * stillschweigend nichts oder Standardwerte:
 * - Icon-Namen. Gueltig sind die Namen von Font Awesome (klein, mit
 *   Bindestrich, z. B. "solar-panel").
 * - Vorlagen. Deshalb immer die Konstanten VARIABLE_TEMPLATE_* nehmen, nie
 *   eine GUID von Hand.
 *
 * Die Datei ist in SymconDeye, SymconSolakonONE, SymconMennekesAmtron und
 * SymconSMA gleich, bis auf den Namensraum (wie VerbindungKette.php).
 */
trait Darstellung
{
    /**
     * Icons, die fruehere Fassungen dieser Module am Objekt gesetzt haben
     * (Namen aus dem alten WebFront). Sie verdecken das Icon der Darstellung
     * und werden deshalb einmal entfernt, s. registriereVariable().
     */
    private const ALTE_ICONS = ['Alert', 'Battery', 'Car', 'Clock', 'Electricity', 'EnergyProduction', 'EnergySolar',
        'Gauge', 'Hourglass', 'Information', 'Lightning', 'Lock', 'Network', 'Notebook', 'Ok', 'Power', 'Remote',
        'Speedo', 'Temperature', 'Warning'];

    /**
     * Statusvariable anlegen oder ihre Darstellung nachziehen.
     *
     * Das Icon steht in der Darstellung. Datum/Zeit und Dauer kennen dort
     * keins; bei ihnen setzt das Modul es einmal am Objekt, wenn die
     * Variable neu ist. Ein Icon am Objekt hat Vorrang vor der Darstellung
     * und laesst sich in der Konsole frei aendern.
     */
    private function registriereVariable(string $ident, string $name, int $typ, array $darstellung, int $position): void
    {
        $objektIcon = '';
        $mitIcon = [VARIABLE_PRESENTATION_VALUE_PRESENTATION, VARIABLE_PRESENTATION_SLIDER, VARIABLE_PRESENTATION_ENUMERATION];
        if (!in_array($darstellung['PRESENTATION'], $mitIcon, true)) {
            $objektIcon = (string) ($darstellung['ICON'] ?? '');
            unset($darstellung['ICON']);
        }
        // MIN und MAX muessen den Typ der Variable haben, bei Ganzzahlen
        // also int statt float.
        foreach (['MIN', 'MAX'] as $grenze) {
            if (isset($darstellung[$grenze])) {
                $darstellung[$grenze] = $typ === VARIABLETYPE_INTEGER
                    ? (int) round($darstellung[$grenze]) : (float) $darstellung[$grenze];
            }
        }

        $neu = match ($typ) {
            VARIABLETYPE_BOOLEAN => $this->RegisterVariableBoolean($ident, $name, $darstellung, $position),
            VARIABLETYPE_INTEGER => $this->RegisterVariableInteger($ident, $name, $darstellung, $position),
            VARIABLETYPE_FLOAT   => $this->RegisterVariableFloat($ident, $name, $darstellung, $position),
            default              => $this->RegisterVariableString($ident, $name, $darstellung, $position),
        };

        $id = $this->GetIDForIdent($ident);
        if ($id === false) {
            return;
        }
        $ist = IPS_GetObject($id)['ObjectIcon'];
        if ($neu ? $objektIcon !== '' : in_array($ist, self::ALTE_ICONS, true)) {
            IPS_SetIcon($id, $objektIcon);
        }
    }

    /**
     * Vorlage von IP-Symcon fuer die Darstellung "Wert". $abweichend ersetzt
     * einzelne Parameter der Vorlage, z. B. ['ICON' => 'solar-panel',
     * 'MAX' => 2400]. Die Vorlage "Leistung" zeigt ab 1000 W in kW; mit
     * 'INTERVALS_ACTIVE' => false bleibt es bei W (fuer Werte mit Vorzeichen,
     * weil die Vorlage nur positive Werte umrechnet).
     */
    private static function pVorlage(string $vorlage, array $abweichend = []): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'TEMPLATE' => $vorlage] + $abweichend;
    }

    /** Zahl mit Einheit, fuer die es keine Vorlage gibt (kWh, mV, °C am Geraet). */
    private static function pWert(string $suffix, int $digits, string $icon, float $min = 0.0, float $max = 0.0): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'SUFFIX' => $suffix, 'DIGITS' => $digits,
                'ICON' => $icon, 'MIN' => $min, 'MAX' => $max];
    }

    /**
     * Feste Texte fuer Ganzzahlen. Nicht die Darstellung "Aufzaehlung": Die
     * verlangt eine Aktion an der Variable, und ohne Aktion zeigt die
     * Kachel-Visualisierung nur die rohe Zahl. Die Darstellung "Wert" kennt
     * fuer Ganzzahlen Intervalle mit festem Text.
     */
    private static function pAufz(array $optionen, string $icon): array
    {
        $iv = [];
        foreach ($optionen as $wert => $text) {
            $iv[] = ['IntervalMinValue' => $wert, 'IntervalMaxValue' => $wert, 'ConstantActive' => true, 'ConstantValue' => $text,
                     'ConversionFactor' => 1, 'PrefixActive' => false, 'PrefixValue' => '', 'IconActive' => false, 'IconValue' => '',
                     'ColorActive' => false, 'ColorValue' => -1, 'ContentColorActive' => false, 'ContentColorValue' => -1,
                     'SuffixActive' => false, 'SuffixValue' => '', 'DigitsActive' => false, 'DigitsValue' => 0];
        }
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON' => $icon, 'DIGITS' => 0,
                'INTERVALS_ACTIVE' => true, 'INTERVALS' => json_encode($iv)];
    }

    /**
     * Feste Texte fuer Ja/Nein-Werte, aus demselben Grund wie pAufz. Ohne
     * Aktion zeigte die Kachel-Visualisierung sonst ein rotes "Aus".
     */
    private static function pBool(string $aus, string $an, string $icon): array
    {
        $o = [];
        foreach ([[false, $aus], [true, $an]] as [$wert, $text]) {
            $o[] = ['Value' => $wert, 'Caption' => $text, 'IconActive' => false, 'IconValue' => '',
                    'ColorActive' => false, 'ColorValue' => -1, 'ContentColorActive' => false, 'ContentColorValue' => -1];
        }
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON' => $icon, 'OPTIONS' => json_encode($o)];
    }

    /** Text. Mehrzeilig fuer Listen, die das Modul mit Zeilenumbruch fuellt. */
    private static function pText(string $icon, bool $mehrzeilig = false): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON' => $icon, 'MULTILINE' => $mehrzeilig];
    }

    /** Zeitpunkt, kurz: Tag und Monat, Stunde und Minute. */
    private static function pZeit(string $icon = 'clock'): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_DATE_TIME, 'DATE' => 2, 'TIME' => 1, 'MONTH_TEXT' => false, 'ICON' => $icon];
    }

    /**
     * Dauer in Sekunden. Format 1 = Minuten und Sekunden, 2 = Stunden,
     * Minuten und Sekunden. Die Vorlagen "Verbleibende Zeit" und "Vergangene
     * Zeit" passen hier nicht: Sie erwarten einen Zeitpunkt in der Variable,
     * keine Sekundenzahl.
     */
    private static function pDauer(int $format = 1, string $icon = 'hourglass-half'): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_DURATION, 'FORMAT' => $format, 'COUNTDOWN_TYPE' => 0,
                'MILLISECONDS' => false, 'ICON' => $icon];
    }
}
