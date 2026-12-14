<?php

namespace Nexor\Cms\Support;

use Nexor\Cms\Enums\License;
use Nexor\Cms\Support\License\Host;
use Nexor\Cms\Support\License\LicenseKey;
use Nexor\Cms\Support\License\Signature;

/**
 * Лицензия сайта: разбор ключа и то, что из него следует.
 *
 * Редакция у CMS одна — всё доступно всем. Ключ отвечает за домен: ключ,
 * выданный на `site.ru`, на другом домене не действует. Что делать с чужим
 * доменом, решает `nexor.license_guard` и middleware `EnsureLicensedHost` —
 * здесь только состояние. Окружение (`APP_ENV`) на проверку не влияет: это
 * строка в `.env`, и ей снималась бы вся защита.
 *
 * Редакция в старых ключах (Lite, Standart) больше ничего не ограничивает —
 * такие ключи действуют как обычные.
 */
class Licensing
{
    /** Состояния лицензии для панели. */
    public const OK = 'ok';

    public const NONE = 'none';

    public const INVALID = 'invalid';

    public const EXPIRED = 'expired';

    /** Ключ выдан на другой домен. */
    public const FOREIGN = 'foreign';

    /** База привязана к другой установке. */
    public const MOVED = 'moved';

    /**
     * Публичный ключ издателя.
     *
     * Лежит в коде, а не в конфиге: из `.env` его можно было бы подменить своим
     * и подписывать ключи самому. Им лицензию можно только проверить —
     * приватная половина в репозиторий не попадает.
     */
    public const PUBLIC_KEY = 'MFkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDQgAEqWWTJRu4z/3zM7mmJVkSNfB1KcuYjzz+3YgPh+uofTBw9IKil/cJ7oLYuRj+uGrpS15eJ3UeZHhNB+ZPSI/U9g==';

    /** Другой издатель — только для тестов, они подписывают ключи сами. */
    protected static ?string $issuer = null;

    protected static ?LicenseKey $parsed = null;

    protected static ?string $parsedFrom = null;

    /**
     * Ключ сайта или null, если его нет или он не прошёл проверку.
     */
    public static function key(): ?LicenseKey
    {
        $raw = trim((string) config('nexor.license_key'));

        if ($raw === '') {
            self::$parsed = null;
            self::$parsedFrom = null;

            return null;
        }

        if (self::$parsedFrom !== $raw) {
            self::$parsed = LicenseKey::parse($raw, self::publicKey());
            self::$parsedFrom = $raw;
        }

        return self::$parsed;
    }

    /**
     * Редакция одна: всё доступно и с ключом, и без. Метод оставлен для модулей,
     * которые спрашивают уровень лицензии.
     */
    public static function edition(): License
    {
        return License::Pro;
    }

    /**
     * Состояние лицензии для домена — по умолчанию для текущего.
     */
    public static function status(?string $host = null): string
    {
        $host = Host::normalise($host ?? Host::current());
        $raw = trim((string) config('nexor.license_key'));
        $key = self::key();

        // Домен проверяется не всегда: на своей машине лицензия мешала бы работать.
        $bound = ! self::exempt($host);

        return match (true) {
            $bound && ! Install::matches($host) => self::MOVED,
            $raw === '' => self::NONE,
            $key === null => self::INVALID,
            $key->isExpired() => self::EXPIRED,
            $bound && ! $key->matches($host) => self::FOREIGN,
            default => self::OK,
        };
    }

    /**
     * Сайт запущен не там, где его лицензировали.
     */
    public static function misplaced(?string $host = null): bool
    {
        return in_array(self::status($host), [self::FOREIGN, self::MOVED], true);
    }

    /**
     * Что показать в панели.
     *
     * @return array{status: string, expires_at: string|null, number: string|null, host: string|null, current_host: string, install: string|null, message: string|null}
     */
    public static function state(?string $host = null): array
    {
        $host = Host::normalise($host ?? Host::current());
        $status = self::status($host);
        $key = self::key();

        return [
            'status' => $status,
            'expires_at' => $key?->expiresAt ? date('c', $key->expiresAt) : null,
            'number' => $key?->number(),
            'host' => $key?->host,
            'current_host' => $host,
            'install' => Install::id(),
            'message' => match ($status) {
                self::NONE => 'Лицензионный ключ не введён.',
                self::INVALID => 'Лицензионный ключ не прошёл проверку. Проверьте, что он скопирован целиком.',
                self::EXPIRED => 'Срок лицензии истёк — нужен новый ключ.',
                self::FOREIGN => 'Ключ выдан на домен '.($key?->host ?? '—').', а сайт открыт на '.$host.'.',
                self::MOVED => 'Эта база привязана к сайту '.(Install::host() ?? '—').', а открыта на '.$host.'.',
                default => null,
            },
        ];
    }

    /**
     * Публичный ключ издателя в виде PEM.
     */
    public static function publicKey(): string
    {
        $value = self::$issuer ?? self::PUBLIC_KEY;

        return str_contains($value, 'BEGIN') ? $value : Signature::pem($value);
    }

    /**
     * Привязку к домену не проверяем только на рабочем адресе: `localhost`,
     * частный IP, домен вида `site.test`.
     */
    public static function exempt(?string $host = null): bool
    {
        return Host::isLocal(Host::normalise($host ?? Host::current()));
    }

    /**
     * Сбрасывает разобранный ключ — нужно тестам и после смены ключа.
     */
    public static function flush(): void
    {
        self::$parsed = null;
        self::$parsedFrom = null;

        Install::flush();
    }
}
