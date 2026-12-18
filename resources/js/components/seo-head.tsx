import { Head } from '@inertiajs/react';
import type { Seo } from '@/types/marketing';

/**
 * Client side of the server-rendered SEO tags (resources/views/app.blade.php):
 * the same head-keys, so navigating between public pages updates them and
 * leaving for the app removes them, without duplicates.
 */
export function SeoHead({ seo }: { seo: Seo }) {
    return (
        <Head title={seo.title}>
            <meta
                head-key="description"
                name="description"
                content={seo.description}
            />
            <link head-key="canonical" rel="canonical" href={seo.canonical} />
            {!seo.index && (
                <meta head-key="robots" name="robots" content="noindex" />
            )}
            <meta head-key="og:type" property="og:type" content={seo.og.type} />
            <meta
                head-key="og:site_name"
                property="og:site_name"
                content={seo.og.site_name}
            />
            <meta head-key="og:url" property="og:url" content={seo.og.url} />
            <meta
                head-key="og:title"
                property="og:title"
                content={seo.og.title}
            />
            <meta
                head-key="og:description"
                property="og:description"
                content={seo.og.description}
            />
            <meta
                head-key="og:image"
                property="og:image"
                content={seo.og.image}
            />
            <meta
                head-key="og:image:width"
                property="og:image:width"
                content={String(seo.og.image_width)}
            />
            <meta
                head-key="og:image:height"
                property="og:image:height"
                content={String(seo.og.image_height)}
            />
            <meta
                head-key="twitter:card"
                name="twitter:card"
                content={seo.twitter.card}
            />
            <meta
                head-key="twitter:title"
                name="twitter:title"
                content={seo.twitter.title}
            />
            <meta
                head-key="twitter:description"
                name="twitter:description"
                content={seo.twitter.description}
            />
            <meta
                head-key="twitter:image"
                name="twitter:image"
                content={seo.twitter.image}
            />
        </Head>
    );
}
