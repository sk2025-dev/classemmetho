<?php

namespace Tests\Unit;

use App\Helpers\PhoneHelper;
use PHPUnit\Framework\TestCase;

class PhoneValidationTest extends TestCase
{
    /**
     * Test la fonction formatPhone
     * Les numéros doivent être stockés sans le préfixe "225" et sans zéro au début (format local CI)
     * Format international : conservé avec code pays
     */
    public function test_format_phone_removes_225_prefix_local()
    {
        // Format local avec 225 -> enlève 225
        $this->assertEquals('102030405', PhoneHelper::formatPhone('225102030405'));
        $this->assertEquals('102030405', PhoneHelper::formatPhone('02250102030405'));
    }

    public function test_format_phone_removes_leading_zero()
    {
        $this->assertEquals('102030405', PhoneHelper::formatPhone('0102030405'));
        $this->assertEquals('702030405', PhoneHelper::formatPhone('0702030405'));
    }

    public function test_format_phone_keeps_10_digits()
    {
        $this->assertEquals('7102030405', PhoneHelper::formatPhone('7102030405'));
        $this->assertEquals('1234567890', PhoneHelper::formatPhone('1234567890'));
    }

    public function test_format_phone_removes_non_digits()
    {
        $this->assertEquals('102030405', PhoneHelper::formatPhone('0102-030-405'));
        // Format international E.164 -> gardé avec code pays
        $this->assertEquals('2250102030405', PhoneHelper::formatPhone('+225 0102 030 405'));
        $this->assertEquals('102030405', PhoneHelper::formatPhone('(0102) 030-405'));
    }

    /**
     * Nouveaux tests : Format international E.164
     */
    public function test_format_phone_international_e164()
    {
        // Format E.164 avec + -> gardé avec code pays
        $this->assertEquals('225701020304', PhoneHelper::formatPhone('+225701020304'));
        $this->assertEquals('33601020304', PhoneHelper::formatPhone('+33601020304'));
        $this->assertEquals('14155551234', PhoneHelper::formatPhone('+14155551234'));
    }

    public function test_format_phone_international_double_zero()
    {
        // Format 00 -> gardé avec code pays
        $this->assertEquals('225701020304', PhoneHelper::formatPhone('00225701020304'));
        $this->assertEquals('33601020304', PhoneHelper::formatPhone('0033601020304'));
    }

    public function test_format_phone_e164_with_plus()
    {
        // formatPhoneE164 ajoute le + si format national CI
        $this->assertEquals('+225701020304', PhoneHelper::formatPhoneE164('0701020304'));
        $this->assertEquals('+225701020304', PhoneHelper::formatPhoneE164('701020304'));
        $this->assertEquals('+225701020304', PhoneHelper::formatPhoneE164('225701020304'));

        // Déjà international -> garde le +
        $this->assertEquals('+33601020304', PhoneHelper::formatPhoneE164('+33601020304'));
        $this->assertEquals('+33601020304', PhoneHelper::formatPhoneE164('0033601020304'));
    }

    /**
     * Test la validation du format de téléphone
     */
    public function test_valid_phone_formats()
    {
        // Format 1: 10 chiffres sans 0 (national CI étendu)
        $this->assertTrue(PhoneHelper::isValidPhone('7102030405'));
        $this->assertTrue(PhoneHelper::isValidPhone('5102030405'));

        // Format 2: 9 chiffres sans 0 (national CI classique)
        $this->assertTrue(PhoneHelper::isValidPhone('701020304'));
        $this->assertTrue(PhoneHelper::isValidPhone('501020304'));

        // Format 3: 11 chiffres avec 0 au début
        $this->assertTrue(PhoneHelper::isValidPhone('07102030405'));
        $this->assertTrue(PhoneHelper::isValidPhone('05102030405'));

        // Format 4: 12 chiffres avec 225
        $this->assertTrue(PhoneHelper::isValidPhone('225102030405'));
        $this->assertTrue(PhoneHelper::isValidPhone('2257102030405'));
    }

    public function test_valid_phone_formats_with_special_chars()
    {
        $this->assertTrue(PhoneHelper::isValidPhone('0102-030-405'));
        $this->assertTrue(PhoneHelper::isValidPhone('+225 7102 030 405'));
        $this->assertTrue(PhoneHelper::isValidPhone('(07) 10-20-30-405'));
    }

    /**
     * Nouveaux tests : Validation format international
     */
    public function test_valid_phone_international_e164()
    {
        // E.164 avec +
        $this->assertTrue(PhoneHelper::isValidPhone('+225701020304'));
        $this->assertTrue(PhoneHelper::isValidPhone('+33601020304'));
        $this->assertTrue(PhoneHelper::isValidPhone('+14155551234'));
        $this->assertTrue(PhoneHelper::isValidPhone('+442071234567'));
    }

    public function test_valid_phone_international_double_zero()
    {
        // Format 00
        $this->assertTrue(PhoneHelper::isValidPhone('00225701020304'));
        $this->assertTrue(PhoneHelper::isValidPhone('0033601020304'));
        $this->assertTrue(PhoneHelper::isValidPhone('0014155551234'));
    }

    public function test_invalid_phone_formats()
    {
        // Trop court
        $this->assertFalse(PhoneHelper::isValidPhone('010203'));

        // Trop long (E.164 max 15 chiffres)
        $this->assertFalse(PhoneHelper::isValidPhone('+225701020304123456')); // 18 chiffres

        // Trop long (00 format max 17 digits = 00 + 15)
        $this->assertFalse(PhoneHelper::isValidPhone('00225701020304123456'));

        // Vide
        $this->assertFalse(PhoneHelper::isValidPhone(''));
        $this->assertFalse(PhoneHelper::isValidPhone(null));

        // Mauvais format
        $this->assertFalse(PhoneHelper::isValidPhone('ABC1234567'));
    }

    /**
     * Test isInternationalFormat
     */
    public function test_is_international_format()
    {
        $this->assertTrue(PhoneHelper::isInternationalFormat('+225701020304'));
        $this->assertTrue(PhoneHelper::isInternationalFormat('00225701020304'));
        $this->assertFalse(PhoneHelper::isInternationalFormat('0701020304'));
        $this->assertFalse(PhoneHelper::isInternationalFormat('701020304'));
        $this->assertFalse(PhoneHelper::isInternationalFormat('225701020304'));
    }

    /**
     * Test getCountryCode
     */
    public function test_get_country_code()
    {
        $this->assertEquals('225', PhoneHelper::getCountryCode('+225701020304'));
        $this->assertEquals('225', PhoneHelper::getCountryCode('00225701020304'));
        $this->assertEquals('33', PhoneHelper::getCountryCode('+33601020304'));
        $this->assertEquals('225', PhoneHelper::getCountryCode('225701020304'));
        $this->assertNull(PhoneHelper::getCountryCode('0701020304'));
        $this->assertNull(PhoneHelper::getCountryCode('701020304'));
    }

    /**
     * Scénarios de test réalistes
     */
    public function test_real_world_scenarios()
    {
        // Scénario 1: Utilisateur tape 0102030405 (local CI)
        $input1 = '0102030405';
        $this->assertTrue(PhoneHelper::isValidPhone($input1));
        $formatted1 = PhoneHelper::formatPhone($input1);
        $this->assertEquals('102030405', $formatted1);

        // Scénario 2: Utilisateur tape 7102030405 (national CI sans zéro)
        $input2 = '7102030405';
        $this->assertTrue(PhoneHelper::isValidPhone($input2));
        $formatted2 = PhoneHelper::formatPhone($input2);
        $this->assertEquals('7102030405', $formatted2);

        // Scénario 3: Utilisateur tape 225102030405 (local avec code pays)
        $input3 = '225102030405';
        $this->assertTrue(PhoneHelper::isValidPhone($input3));
        $formatted3 = PhoneHelper::formatPhone($input3);
        $this->assertEquals('102030405', $formatted3);

        // Scénario 4: Utilisateur tape +225 7 10 20 30 405 (international E.164)
        $input4 = '+225 7 10 20 30 405';
        $this->assertTrue(PhoneHelper::isValidPhone($input4));
        $formatted4 = PhoneHelper::formatPhone($input4);
        $this->assertEquals('2257102030405', $formatted4); // Gardé en format international

        // Format E.164 pour envoi SMS/WhatsApp
        $e164 = PhoneHelper::formatPhoneE164($input4);
        $this->assertEquals('+2257102030405', $e164);
    }

    /**
     * Test la fonction formatCni
     * Normalisation : majuscules, trim, suppression espaces/tirets internes
     */
    public function test_format_cni_normalizes_correctly()
    {
        // Majuscules
        $this->assertEquals('AB123456', PhoneHelper::formatCni('ab123456'));

        // Trim espaces début/fin
        $this->assertEquals('AB123456', PhoneHelper::formatCni('  AB123456  '));

        // Suppression espaces internes
        $this->assertEquals('AB123456', PhoneHelper::formatCni('AB 12 34 56'));

        // Suppression tirets internes
        $this->assertEquals('AB123456', PhoneHelper::formatCni('AB-12-34-56'));

        // Combinaison
        $this->assertEquals('AB123456', PhoneHelper::formatCni('  a-b 12 34-56  '));
    }

    /**
     * Test la validation du format CNI
     * Saisie brute tolérante : ^[A-Z0-9\s-]{6,20}$
     * Après nettoyage : ^[A-Z0-9]{6,20}$
     */
    public function test_valid_cni_formats()
    {
        // Format simple alphanumérique
        $this->assertTrue(PhoneHelper::isValidCni('AB123456'));
        $this->assertTrue(PhoneHelper::isValidCni('1234567890'));

        // Avec espaces
        $this->assertTrue(PhoneHelper::isValidCni('AB 12 34 56'));
        $this->assertTrue(PhoneHelper::isValidCni('  AB123456  '));

        // Avec tirets
        $this->assertTrue(PhoneHelper::isValidCni('AB-12-34-56'));
        $this->assertTrue(PhoneHelper::isValidCni('AB12-3456'));

        // Minuscules (doit passer car regex insensible à la casse)
        $this->assertTrue(PhoneHelper::isValidCni('ab123456'));

        // Longueur min/max
        $this->assertTrue(PhoneHelper::isValidCni('A1B2C3'));      // 6 chars
        $this->assertTrue(PhoneHelper::isValidCni('A'.str_repeat('B', 19))); // 20 chars
    }

    public function test_invalid_cni_formats()
    {
        // Trop court (< 6)
        $this->assertFalse(PhoneHelper::isValidCni('AB123'));
        $this->assertFalse(PhoneHelper::isValidCni('A1'));

        // Trop long (> 20)
        $this->assertFalse(PhoneHelper::isValidCni('A'.str_repeat('B', 20)));

        // Caractères spéciaux non autorisés
        $this->assertFalse(PhoneHelper::isValidCni('AB@123456'));
        $this->assertFalse(PhoneHelper::isValidCni('AB#123456'));
        $this->assertFalse(PhoneHelper::isValidCni('AB.123456'));

        // Vide
        $this->assertFalse(PhoneHelper::isValidCni(''));
        $this->assertFalse(PhoneHelper::isValidCni(null));

        // Seulement espaces/tirets
        $this->assertFalse(PhoneHelper::isValidCni('   '));
        $this->assertFalse(PhoneHelper::isValidCni('---'));
    }

    /**
     * Scénarios de test réalistes CNI
     */
    public function test_real_world_cni_scenarios()
    {
        // Scénario 1: Utilisateur tape avec espaces et tirets
        $input1 = '  AB-12 34-56  ';
        $this->assertTrue(PhoneHelper::isValidCni($input1));
        $formatted1 = PhoneHelper::formatCni($input1);
        $this->assertEquals('AB123456', $formatted1);

        // Scénario 2: Utilisateur tape en minuscules
        $input2 = 'ab123456';
        $this->assertTrue(PhoneHelper::isValidCni($input2));
        $formatted2 = PhoneHelper::formatCni($input2);
        $this->assertEquals('AB123456', $formatted2);

        // Scénario 3: Format CI typique
        $input3 = '12-AB-345678';
        $this->assertTrue(PhoneHelper::isValidCni($input3));
        $formatted3 = PhoneHelper::formatCni($input3);
        $this->assertEquals('12AB345678', $formatted3);
    }
}