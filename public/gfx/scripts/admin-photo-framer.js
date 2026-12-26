/**
 * Frames a photo before an admin's form sends it, the way members do in the
 * app: drag it or use the arrow keys, zoom with the slider. For every
 * <input type="file" data-frame="1000x1000">; with data-square the frame is the
 * rounded square of a profile picture. What stands in the frame replaces the
 * chosen file (a phone's photo the right way up), so the server's own centred
 * crop has nothing left to cut off.
 */
(() => {
    const MOST = 4;
    const between = (value, least, most) => Math.min(Math.max(value, least), most);

    document.querySelectorAll('input[type="file"][data-frame]').forEach((input) => {
        const [width, height] = input.dataset.frame.split('x').map(Number);
        const square = 'square' in input.dataset;

        const tool = document.createElement('div');
        tool.hidden = true;
        tool.className = 'my-2';
        tool.innerHTML = `
            <canvas width="${width}" height="${height}" tabindex="0" role="application"
                aria-label="Photo framing. Drag the photo, or move it with the arrow keys."
                style="display: block; width: 100%; max-width: ${square ? 240 : 480}px; margin: 0 ${square ? 'auto' : '0'}; border-radius: ${square ? '20px' : '8px'}; cursor: grab; touch-action: none;"></canvas>
            <label class="form-label text-start mt-2 mb-0" style="max-width: 480px;">Zoom
                <input type="range" class="form-range" min="1" max="${MOST}" step="0.01" value="1">
            </label>`;
        input.after(tool);

        const canvas = tool.querySelector('canvas');
        const slider = tool.querySelector('input');
        const brush = canvas.getContext('2d');
        let photo = null;
        let zoom = 1;
        // How far the photo's middle is from the frame's, in the framed picture's pixels.
        let x = 0;
        let y = 0;

        const draw = () => {
            const scale = Math.max(width / photo.naturalWidth, height / photo.naturalHeight) * zoom;
            const w = photo.naturalWidth * scale;
            const h = photo.naturalHeight * scale;
            // Never past the photo's edge.
            x = between(x, (width - w) / 2, (w - width) / 2);
            y = between(y, (height - h) / 2, (h - height) / 2);
            brush.fillRect(0, 0, width, height);
            brush.drawImage(photo, (width - w) / 2 + x, (height - h) / 2 + y, w, h);
        };
        const move = (dx, dy) => {
            x += dx;
            y += dy;
            draw();
        };
        const zoomTo = (value) => {
            const next = between(value, 1, MOST);
            x *= next / zoom;
            y *= next / zoom;
            zoom = next;
            slider.value = String(next);
            draw();
        };

        slider.addEventListener('input', () => zoomTo(Number(slider.value)));

        let last = null;
        canvas.addEventListener('pointerdown', (event) => {
            canvas.setPointerCapture(event.pointerId);
            last = event;
        });
        canvas.addEventListener('pointermove', (event) => {
            if (last?.pointerId !== event.pointerId) return;
            const pixels = width / canvas.clientWidth;
            move((event.clientX - last.clientX) * pixels, (event.clientY - last.clientY) * pixels);
            last = event;
        });
        ['pointerup', 'pointercancel'].forEach((name) => canvas.addEventListener(name, () => { last = null; }));

        canvas.addEventListener('keydown', (event) => {
            const step = width / 20;
            const act = {
                ArrowLeft: () => move(-step, 0),
                ArrowRight: () => move(step, 0),
                ArrowUp: () => move(0, -step),
                ArrowDown: () => move(0, step),
                '+': () => zoomTo(zoom + 0.1),
                '-': () => zoomTo(zoom - 0.1),
            }[event.key];
            if (!act) return;
            event.preventDefault();
            act();
        });

        input.addEventListener('change', () => {
            photo = null;
            tool.hidden = true;
            const file = input.files[0];
            if (!file) return;
            const image = new Image();
            // A file that is no picture is sent as it is: the server says what is wrong with it.
            image.onload = () => {
                if (input.files[0] !== file) return;
                photo = image;
                zoom = 1;
                x = 0;
                y = 0;
                slider.value = '1';
                tool.hidden = false;
                draw();
            };
            image.src = URL.createObjectURL(file);
        });

        input.form?.addEventListener('submit', (event) => {
            if (!photo || event.defaultPrevented) return;
            event.preventDefault();
            canvas.toBlob((blob) => {
                photo = null;
                if (blob) {
                    const framed = new DataTransfer();
                    framed.items.add(new File([blob], 'photo.jpg', { type: 'image/jpeg' }));
                    input.files = framed.files;
                }
                input.form.requestSubmit(event.submitter);
            }, 'image/jpeg', 0.92);
        });
    });
})();
