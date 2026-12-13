import React, { useEffect, useState } from 'react';
import { ArrowLeft, ArrowUpRight } from 'lucide-react';
import { examplePosts } from './blog-content.js';
import './blog.css';

const blogUrl = (post) => `/blog/${post.id}`;
const staticDemo = import.meta.env.MODE === 'netlify';
const dateFormat = new Intl.DateTimeFormat('sr-Latn-RS', { dateStyle: 'long', timeZone: 'Europe/Belgrade' });

async function request(action, { id, data, csrf, signal } = {}) {
  const query = new URLSearchParams({ action });
  if (id) query.set('id', id);
  const response = await fetch(`/api/blog.php?${query}`, {
    method: data ? 'POST' : 'GET',
    body: data,
    headers: csrf ? { 'X-CSRF-Token': csrf } : undefined,
    signal,
  });
  const result = await response.json().catch(() => null);
  if (!response.ok || !result) {
    const error = new Error(result?.error || 'Blog trenutno nije dostupan. Pokušajte ponovo.');
    error.status = response.status;
    throw error;
  }
  return result;
}

function PostDate({ post }) {
  return post.publishedAt
    ? <time dateTime={post.publishedAt}>{dateFormat.format(new Date(post.publishedAt))}</time>
    : <span>Primer članka</span>;
}

function PostCard({ post }) {
  return (
    <article className="blog-card">
      {post.image && <img src={post.image} alt={post.imageAlt} loading="lazy" />}
      <div className="blog-card-copy">
        <div className="blog-meta"><PostDate post={post} /></div>
        <h2><a href={blogUrl(post)}>{post.title}</a></h2>
        <p>{post.excerpt}</p>
        <a className="blog-link" href={blogUrl(post)} aria-label={`Pročitajte: ${post.title}`}>
          Pročitajte <ArrowUpRight size={16} aria-hidden="true" />
        </a>
      </div>
    </article>
  );
}

export function Blog({ articleId }) {
  const example = examplePosts.find((post) => post.id === articleId);
  const [result, setResult] = useState(null);
  const [error, setError] = useState('');

  useEffect(() => {
    if (example || staticDemo) return;
    const controller = new AbortController();
    request(articleId ? 'post' : 'posts', { id: articleId, signal: controller.signal })
      .then(setResult)
      .catch((failure) => {
        if (failure.name !== 'AbortError') setError(failure.message);
      });
    return () => controller.abort();
  }, [articleId, example]);

  const post = example || result?.post;
  useEffect(() => {
    const previousTitle = document.title;
    document.title = `${post?.title || 'Blog'} | Raskršća`;
    return () => { document.title = previousTitle; };
  }, [post]);

  if (articleId) {
    return (
      <article className="blog-article">
        <a className="blog-link blog-back" href="/blog"><ArrowLeft size={16} aria-hidden="true" /> Svi tekstovi</a>
        {post ? <>
          <div className="blog-meta"><PostDate post={post} /></div>
          <h1>{post.title}</h1>
          <p className="blog-lead">{post.excerpt}</p>
          {post.image && <img className="blog-cover" src={post.image} alt={post.imageAlt} />}
          <div className="blog-body">
            {post.body.split(/\r?\n(?:[ \t]*\r?\n)+/).map((paragraph, index) => (
              <p key={index}>{paragraph}</p>
            ))}
          </div>
        </> : <p role="status">{staticDemo ? 'Traženi tekst nije pronađen.' : error || 'Učitavanje teksta…'}</p>}
      </article>
    );
  }

  return (
    <>
      <section className="page-hero blog-hero">
        <div className="eyebrow">BLOG RASKRŠĆA</div>
        <h1>Prostor za <em>razmišljanje.</em></h1>
        <p>Tekstovi o svakodnevnim izazovima, odnosima i promenama koje nas prate.</p>
      </section>
      <section className="blog-list" aria-label="Tekstovi na blogu">
        {error && <p role="status">Objavljeni tekstovi trenutno nisu dostupni. Ispod su primeri članaka.</p>}
        {!staticDemo && !result && !error && <p role="status">Učitavanje tekstova…</p>}
        <div className="blog-grid">
          {[...(result?.posts || []), ...examplePosts].map((item) => <PostCard key={item.id} post={item} />)}
        </div>
      </section>
    </>
  );
}

function OwnerEditor({ session, onSessionChange }) {
  const [posts, setPosts] = useState([]);
  const [draft, setDraft] = useState(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [listError, setListError] = useState('');
  const [saved, setSaved] = useState(null);
  const [imageName, setImageName] = useState('');
  const [formVersion, setFormVersion] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    request('posts', { signal: controller.signal }).then(({ posts }) => {
      setPosts((current) => [...current, ...posts.filter((post) => !current.some((item) => item.id === post.id))]);
    }).catch((failure) => {
      if (failure.name !== 'AbortError') setListError(failure.message);
    });
    return () => controller.abort();
  }, []);

  async function run(action) {
    setBusy(true);
    setError('');
    try {
      await action();
    } catch (failure) {
      setError(failure.message);
    } finally {
      setBusy(false);
    }
  }

  function openEditor(post) {
    setDraft(post);
    setSaved(null);
    setError('');
    setImageName('');
    setFormVersion((value) => value + 1);
  }

  function save(event) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    if (draft) data.set('version', draft.version);
    if (data.get('image')?.size > 4 * 1024 * 1024) {
      setError('Fotografija mora biti manja od 4 MB.');
      return;
    }
    run(async () => {
      const { post } = await request('save', { id: draft?.id, data, csrf: session.csrf });
      setPosts((current) => draft
        ? current.map((item) => item.id === post.id ? post : item)
        : [post, ...current]);
      openEditor(post);
      setSaved(post);
    });
  }

  return (
    <div className="editor-layout">
      <section className="editor-panel">
        <div className="editor-heading">
          <h2>{draft ? 'Izmena teksta' : 'Novi tekst'}</h2>
          <button type="button" className="blog-link" disabled={busy} onClick={() => run(async () => {
            await request('logout', { data: new FormData(), csrf: session.csrf });
            onSessionChange(await request('session'));
          })}>Odjavite se</button>
        </div>
        {error && <p className="editor-error" role="alert">{error}</p>}
        {saved && <p className="editor-success" role="status">
          Tekst je objavljen. <a href={blogUrl(saved)}>Pogledajte na blogu</a>
        </p>}
        <form key={formVersion} className="editor-form" onSubmit={save}>
          <fieldset disabled={busy}>
            <label>Naslov<input name="title" maxLength={120} defaultValue={draft?.title} required /></label>
            <label>Kratak opis za listu tekstova
              <textarea name="excerpt" rows={2} maxLength={280} defaultValue={draft?.excerpt} required />
            </label>
            <label>Tekst članka
              <span className="editor-hint">Odvojite pasuse praznim redom.</span>
              <textarea name="body" rows={10} maxLength={20000} defaultValue={draft?.body} required />
            </label>
            {draft?.image && <img className="editor-thumbnail" src={draft.image} alt={draft.imageAlt} />}
            <label>{draft?.image ? 'Zamenska fotografija' : 'Naslovna fotografija (opciono)'}
              <span className="editor-hint">JPG, PNG ili WebP, do 4 MB.</span>
              <input name="image" type="file" accept="image/jpeg,image/png,image/webp"
                onChange={(event) => setImageName(event.target.files[0]?.name || '')} />
            </label>
            {(imageName || draft?.image) && <label>Kratak opis fotografije
              <input name="imageAlt" maxLength={180} defaultValue={draft?.imageAlt} required />
            </label>}
            <button className="button" type="submit">
              {busy ? 'Sačekajte…' : draft ? 'Sačuvajte izmene' : 'Objavite tekst'}
              <ArrowUpRight size={16} aria-hidden="true" />
            </button>
          </fieldset>
        </form>
      </section>
      <aside className="editor-panel editor-sidebar">
        <h2>Objavljeni tekstovi</h2>
        {listError && <p role="alert">{listError}</p>}
        <button type="button" className="button secondary" disabled={busy} onClick={() => openEditor(null)}>
          Novi tekst
        </button>
        {posts.length === 0 && !listError && <p>Ovde će se pojaviti tekstovi koje objavite.</p>}
        <ul>
          {posts.map((post) => <li key={post.id}>
            <button type="button" className="blog-link" disabled={busy} onClick={() => run(async () => {
              const result = await request('post', { id: post.id });
              openEditor(result.post);
            })}>{post.title}<ArrowUpRight size={14} aria-hidden="true" /></button>
          </li>)}
        </ul>
      </aside>
    </div>
  );
}

export function BlogAdmin() {
  const [session, setSession] = useState(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    const previousTitle = document.title;
    document.title = 'Uredništvo | Raskršća';
    const robots = document.createElement('meta');
    robots.name = 'robots';
    robots.content = 'noindex';
    document.head.append(robots);
    const controller = new AbortController();
    if (!staticDemo) {
      request('session', { signal: controller.signal }).then(setSession).catch((failure) => {
        if (failure.name !== 'AbortError') setError(failure.message);
      });
    }
    return () => {
      controller.abort();
      robots.remove();
      document.title = previousTitle;
    };
  }, []);

  async function login(event) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    setBusy(true);
    setError('');
    try {
      setSession(await request('login', { data, csrf: session.csrf }));
    } catch (failure) {
      setError(failure.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="editor-page">
      <a className="blog-link blog-back" href="/blog"><ArrowLeft size={16} aria-hidden="true" /> Nazad na blog</a>
      <h1>Uredništvo</h1>
      {session?.owner ? <OwnerEditor session={session} onSessionChange={setSession} /> :
        <div className="editor-panel editor-login">
          <h2>Prijava</h2>
          {error && <p className="editor-error" role="alert">{error}</p>}
          {staticDemo && <p>Ovo je statički prikaz sajta. Prijava i objavljivanje dostupni su na verziji sa PHP hostingom.</p>}
          {!staticDemo && !session && !error && <p role="status">Provera prijave…</p>}
          {session && !session.configured && <p>Nalozi uredništva još nisu podešeni.</p>}
          {session?.configured && <form onSubmit={login} className="editor-form">
            <fieldset disabled={busy}>
              <label>Mejl adresa<input type="email" name="email" maxLength={254} autoComplete="username" required /></label>
              <label>Lozinka<input type="password" name="password" autoComplete="current-password" required /></label>
              <button className="button" type="submit">{busy ? 'Prijavljivanje…' : 'Prijavite se'}</button>
            </fieldset>
          </form>}
        </div>}
    </section>
  );
}
