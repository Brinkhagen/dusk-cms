import { useLayoutEffect, useRef, useState } from 'react';
import { copy } from './copy';

export type ContentBlock = { type: 'hero' | 'heading' | 'subheading' | 'paragraph' | 'image' | 'link'; value: string };
export type EditableBlock = ContentBlock & { editorId: string };
export function editableBlock({ type, value }: ContentBlock): EditableBlock {
  return { type, value, editorId: crypto.randomUUID() };
}
export const maxBlocks = 80;
type Choice = { id: string; width: number; height: number; alt: string };

export function ContentBlocksEditor({ blocks, onChange, disabled }: {
  blocks: EditableBlock[];
  onChange: (blocks: EditableBlock[]) => void;
  disabled: boolean;
}) {
  const [images, setImages] = useState<Choice[]>([]);
  const [before, setBefore] = useState<string | null>(null);
  const [loaded, setLoaded] = useState(false);
  const [loading, setLoading] = useState(false);
  const [failed, setFailed] = useState(false);
  const [announcement, setAnnouncement] = useState('');
  const [dropTarget, setDropTarget] = useState<string>();
  const dragged = useRef<string>(null);
  const controls = useRef<HTMLFieldSetElement>(null);
  const moved = useRef<{ id: string; direction: number } | null>(null);
  useLayoutEffect(() => {
    const pending = moved.current;
    if (!pending) return;
    moved.current = null;
    const row = controls.current?.querySelector(`[data-block="${pending.id}"]`);
    const button = row?.querySelector<HTMLButtonElement>(`[data-move="${pending.direction}"]:not(:disabled)`)
      ?? row?.querySelector<HTMLButtonElement>('[data-move]:not(:disabled)');
    button?.focus();
  }, [blocks]);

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
    onChange([...blocks, editableBlock({ type, value: '' })]);
    if (type === 'image' && !loading) void loadImages();
  }

  function replace(index: number, value: string) {
    onChange(blocks.map((block, position) => position === index ? { ...block, value } : block));
  }

  function replaceText(index: number, input: HTMLInputElement | HTMLTextAreaElement, size: number) {
    input.setCustomValidity(Array.from(input.value.trim()).length > size ? copy.blockTooLong : '');
    replace(index, input.value);
  }

  function move(index: number, target: number, keepFocus: boolean) {
    if (index === target || index < 0 || target < 0 || target >= blocks.length) return;
    const block = blocks[index];
    const next = blocks.filter((_, position) => position !== index);
    next.splice(target, 0, block);
    if (keepFocus) moved.current = { id: block.editorId, direction: Math.sign(target - index) };
    setAnnouncement(copy.blockMoved.replace('{position}', String(target + 1)).replace('{total}', String(next.length)));
    onChange(next);
  }

  function endDrag() {
    dragged.current = null;
    setDropTarget(undefined);
  }

  return (
    <fieldset className="grid gap-3" ref={controls}>
      <legend className="font-semibold">{copy.contentBlocks}</legend>
      <p className="sr-only" role="status">{announcement}</p>
      {failed && <p role="alert">{copy.mediaLoadError}</p>}
      {blocks.map((block, index) => <div key={block.editorId} data-block={block.editorId}
        className="grid gap-2 rounded-lg border border-line p-3 data-[target=true]:outline-2 data-[target=true]:outline-action"
        data-target={dropTarget === block.editorId}
        onDragOver={(event) => {
          if (disabled || !dragged.current || dragged.current === block.editorId) return;
          event.preventDefault();
          event.dataTransfer.dropEffect = 'move';
          setDropTarget(block.editorId);
        }}
        onDragLeave={(event) => {
          if (!(event.relatedTarget instanceof Node) || !event.currentTarget.contains(event.relatedTarget)) {
            setDropTarget(previous => previous === block.editorId ? undefined : previous);
          }
        }}
        onDrop={(event) => {
          if (disabled || !dragged.current) return;
          event.preventDefault();
          move(blocks.findIndex(candidate => candidate.editorId === dragged.current), index, false);
          endDrag();
        }}>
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
        {block.type === 'paragraph' && <div className="grid gap-1">
          <label htmlFor={`paragraph-${block.editorId}`}>{copy.blockParagraph}</label>
          <textarea id={`paragraph-${block.editorId}`} className="control min-h-24" required maxLength={4000} value={block.value}
            onChange={(event) => replaceText(index, event.target, 2000)} />
        </div>}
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
          {!disabled && blocks.length > 1 && <span className="control cursor-grab select-none" draggable
            onDragStart={(event) => {
              dragged.current = block.editorId;
              event.dataTransfer.effectAllowed = 'move';
              event.dataTransfer.setData('application/x-dusk-block', block.editorId);
            }}
            onDragEnd={endDrag}>{copy.dragBlock}</span>}
          <button type="button" className="control" data-move="-1" disabled={disabled || index === 0}
            onClick={() => move(index, index - 1, true)}>{copy.moveBlockUp}</button>
          <button type="button" className="control" data-move="1" disabled={disabled || index === blocks.length - 1}
            onClick={() => move(index, index + 1, true)}>{copy.moveBlockDown}</button>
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
