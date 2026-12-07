import { useState } from 'react';
import { copy } from './copy';

export type ContentBlock = { type: 'heading' | 'paragraph' | 'image'; value: string };
type Choice = { id: string; width: number; height: number; alt: string };

export function ContentBlocksEditor({ blocks, onChange, disabled }: {
  blocks: ContentBlock[];
  onChange: (blocks: ContentBlock[]) => void;
  disabled: boolean;
}) {
  const [images, setImages] = useState<Choice[]>([]);
  const [before, setBefore] = useState<string | null>(null);
  const [loaded, setLoaded] = useState(false);
  const [loading, setLoading] = useState(false);
  const [failed, setFailed] = useState(false);

  async function loadImages(cursor?: string) {
    setLoading(true);
    setFailed(false);
    try {
      const suffix = cursor ? `?before=${encodeURIComponent(cursor)}` : '';
      const response = await fetch(`/admin/media${suffix}`, { cache: 'no-store' });
      if (!response.ok) throw new Error();
      const next = await response.json() as { media: Choice[]; before: string | null };
      setImages((previous) => cursor ? [...previous, ...next.media] : next.media);
      setBefore(next.before);
      setLoaded(true);
    } catch {
      setFailed(true);
    } finally {
      setLoading(false);
    }
  }

  function add(type: ContentBlock['type']) {
    onChange([...blocks, { type, value: '' }]);
    if (type === 'image' && !loaded && !loading) void loadImages();
  }

  function replace(index: number, value: string) {
    onChange(blocks.map((block, position) => position === index ? { ...block, value } : block));
  }

  function move(index: number, shift: number) {
    const next = [...blocks];
    const target = index + shift;
    [next[index], next[target]] = [next[target], next[index]];
    onChange(next);
  }

  return (
    <fieldset className="grid gap-3">
      <legend className="font-semibold">{copy.contentBlocks}</legend>
      {failed && <p role="alert">{copy.mediaLoadError}</p>}
      {blocks.map((block, index) => <div key={index} className="grid gap-2 rounded-lg border border-line p-3">
        {block.type === 'heading' && <label className="grid gap-1">
          {copy.blockHeading}
          <input className="control" required maxLength={200} value={block.value}
            onChange={(event) => replace(index, event.target.value)} />
        </label>}
        {block.type === 'paragraph' && <label className="grid gap-1">
          {copy.blockParagraph}
          <textarea className="control min-h-24" required maxLength={2000} value={block.value}
            onChange={(event) => replace(index, event.target.value)} />
        </label>}
        {block.type === 'image' && <label className="grid gap-1">
          {copy.blockImage}
          <select className="control" required value={block.value} onChange={(event) => replace(index, event.target.value)}>
            <option value="">{copy.chooseBlockImage}</option>
            {block.value && !images.some((image) => image.id === block.value) &&
              <option value={block.value}>{copy.currentBlockImage}</option>}
            {images.map((image) => <option key={image.id} value={image.id}>
              {image.alt || `${image.width} × ${image.height}`}
            </option>)}
          </select>
        </label>}
        <div className="flex flex-wrap gap-2">
          <button type="button" className="control" disabled={disabled || index === 0}
            onClick={() => move(index, -1)}>{copy.moveBlockUp}</button>
          <button type="button" className="control" disabled={disabled || index === blocks.length - 1}
            onClick={() => move(index, 1)}>{copy.moveBlockDown}</button>
          <button type="button" className="control" disabled={disabled}
            onClick={() => onChange(blocks.filter((_, position) => position !== index))}>{copy.removeBlock}</button>
        </div>
      </div>)}
      <div className="flex flex-wrap gap-2">
        <button type="button" className="control" disabled={disabled || blocks.length === 16}
          onClick={() => add('heading')}>{copy.addHeading}</button>
        <button type="button" className="control" disabled={disabled || blocks.length === 16}
          onClick={() => add('paragraph')}>{copy.addParagraph}</button>
        <button type="button" className="control" disabled={disabled || blocks.length === 16}
          onClick={() => add('image')}>{copy.addImage}</button>
        {blocks.some((block) => block.type === 'image') && !loaded &&
          <button type="button" className="control" disabled={disabled || loading}
            onClick={() => void loadImages()}>{copy.loadBlockImages}</button>}
        {before && <button type="button" className="control" disabled={disabled || loading}
          onClick={() => void loadImages(before)}>{copy.olderMedia}</button>}
      </div>
    </fieldset>
  );
}
