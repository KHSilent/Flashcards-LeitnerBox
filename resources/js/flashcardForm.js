export const typeOptions = [
    { value: 'english-active', labelKey: 'cards.englishActive' },
    { value: 'english-passive', labelKey: 'cards.englishPassive' },
    { value: 'other', labelKey: 'cards.otherType' },
];

export function blankSide(content = '', sideNumber = 1) {
    return {
        side_number: sideNumber,
        content,
        images_text: '',
        audios_text: '',
        audio_descriptions: {},
        audio_file_descriptions: [],
        image_files: [],
        audio_files: [],
    };
}

export function linesToArray(value) {
    return String(value || '').split('\n').map((item) => item.trim()).filter(Boolean);
}

export function editCardForm(card) {
    return {
        title: card.title || '',
        type: card.type || 'other',
        sides: card.sides.map((side) => {
            const images = side.raw_images || side.images || [];
            const audios = side.raw_audios || side.audios || [];

            return {
                ...blankSide(side.content, side.side_number),
                images_text: images.join('\n'),
                audios_text: audios.join('\n'),
                image_urls: Object.fromEntries(images.map((image, index) => [image, side.images?.[index] || image])),
                audio_urls: Object.fromEntries(audios.map((audio, index) => [audio, side.audios?.[index] || audio])),
                audio_descriptions: Object.fromEntries(audios.map((audio, index) => [audio, side.audio_descriptions?.[index] || ''])),
            };
        }),
    };
}

export function mediaUrl(value) {
    if (/^(https?:\/\/|\/)/i.test(value)) return value;
    if (/^(storage|uploads)\//.test(value)) return '/' + value;
    return '/storage/' + value;
}

export function cardFormData(form, method = null) {
    const data = new FormData();

    if (method) {
        data.append('_method', method);
    }

    data.append('title', form.title || '');
    data.append('type', form.type || 'other');

    form.sides.forEach((side, index) => {
        data.append(`sides[${index}][side_number]`, side.side_number);
        data.append(`sides[${index}][content]`, side.content);
        linesToArray(side.images_text).forEach((url) => {
            data.append(`sides[${index}][images][]`, url);
        });
        linesToArray(side.audios_text).forEach((url, audioIndex) => {
            data.append(`sides[${index}][audios][${audioIndex}]`, url);
            data.append(`sides[${index}][audio_descriptions][${audioIndex}]`, side.audio_descriptions[url] || '');
        });
        side.image_files.forEach((file) => {
            data.append(`sides[${index}][image_files][]`, file);
        });
        side.audio_files.forEach((file, audioIndex) => {
            data.append(`sides[${index}][audio_files][${audioIndex}]`, file);
            data.append(`sides[${index}][audio_file_descriptions][${audioIndex}]`, side.audio_file_descriptions[audioIndex] || '');
        });
    });

    return data;
}
