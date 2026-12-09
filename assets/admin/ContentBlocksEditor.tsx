import { useState } from 'react';
import { copy } from './copy';

export type ContentBlock = { type: 'hero' | 'heading' | 'subheading' | 'paragraph' | 'image' | 'link'; value: string };
const maxBlocks = 80;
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
    if (type === 'image' && !loading) void loadImages();
  }

  function replace(index: number, value: string) {
    onChange(blocks.map((block, position) => position === index ? { ...block, value } : block));
  }

  function replaceText(index: number, input: HTMLInputElement | HTMLTextAreaElement, size: number) {
    input.setCustomValidity(Array.from(input.value.trim()).length > size ? copy.blockTooLong : '');
    replace(index, input.value);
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
        {(block.type === 'hero' || block.type === 'heading' || block.type === 'subheading') && <label className="grid gap-1">
          {block.type === 'hero' ? copy.blockHero : block.type === 'heading' ? copy.blockHeading : copy.blockSubheading}
          <input className="control" required maxLength={400} value={block.value}
            onChange={(event) => replaceText(index, event.target, 200)} />
        </label>}
        {block.type === 'link' && <div className="grid gap-2">
          <label className="grid gap-1">{copy.blockLinkLabel}
            <input className="control" required maxLength={240} value={block.value.split('\n')[0]}
              onChange={(event) => {
                event.target.setCustomValidity(Array.from(event.target.value).length > 120 ? copy.blockTooLong : '');
                replace(index, event.target.value + '\n' + (block.value.split('\n')[1] ?? ''));
              }} />
          </label>
          <label className="grid gap-1">{copy.blockLinkDestination}
            <input className="control" required maxLength={2048} placeholder="/pages/about"
              value={block.value.split('\n')[1] ?? ''}
              onChange={(event) => replace(index, block.value.split('\n')[0] + '\n' + event.target.value)} />
          </label>
        </div>}
        {block.type === 'paragraph' && <label className="grid gap-1">
          {copy.blockParagraph}
          <textarea className="control min-h-24" required maxLength={4000} value={block.value}
            onChange={(event) => replaceText(index, event.target, 2000)} />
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
        <button type="button" className="control" disabled={disabled || blocks.length >= maxBlocks}
          onClick={() => add('heading')}>{copy.addHeading}</button>
        <button type="button" className="control" disabled={disabled || blocks.length >= maxBlocks}
          onClick={() => add('hero')}>{copy.addHero}</button>
        <button type="button" className="control" disabled={disabled || blocks.length >= maxBlocks}
          onClick={() => add('subheading')}>{copy.addSubheading}</button>
        <button type="button" className="control" disabled={disabled || blocks.length >= maxBlocks}
          onClick={() => add('paragraph')}>{copy.addParagraph}</button>
        <button type="button" className="control" disabled={disabled || blocks.length >= maxBlocks}
          onClick={() => add('link')}>{copy.addLink}</button>
        <button type="button" className="control" disabled={disabled || blocks.length >= maxBlocks}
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
