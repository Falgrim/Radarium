const showRooms = document.querySelectorAll('.show-room-old')

for (let showRoom of showRooms) {
    showRoom.addEventListener('click', ()=> {
        showRoom.classList.toggle('open');
    });
}

const listTags = document.querySelectorAll('.list-group.tags .list-group-item')

for (let listTag of listTags) {
    listTag.addEventListener('click', ()=> {
        listTag.classList.add('d-none');
    });
}

const rateStars = document.querySelectorAll('.rate-stars .star');

for (let star of rateStars) {
    star.addEventListener('click', ()=> {
        star.classList.toggle('yes');
    });
}

var slimSelectSettings = {
    placeholderText: 'Выберите специализацию',
    searchPlaceholder: 'Поиск',
    searchText: 'Ничего не найдено'
};
var selectSpecialization = document.querySelector('#selectElement') || document.querySelector('#selectElementBuilders');
var specializationSlim = null;
if (selectSpecialization) {
    specializationSlim = new SlimSelect({
        select: selectSpecialization,
        settings: slimSelectSettings
    });

    // Клик по жирному названию группы = бывший «Вся группа» (все листья ветки).
    if (selectSpecialization.id === 'selectElementBuilders') {
        document.addEventListener('click', function (e) {
            var labelText = e.target.closest('.ss-optgroup-label-text');
            if (!labelText || !specializationSlim) {
                return;
            }
            var title = (labelText.textContent || '').trim();
            if (!title) {
                return;
            }
            var childValues = [];
            selectSpecialization.querySelectorAll('optgroup').forEach(function (og) {
                if ((og.label || '').trim() !== title) {
                    return;
                }
                og.querySelectorAll('option').forEach(function (opt) {
                    childValues.push(String(opt.value));
                });
            });
            if (!childValues.length) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            var selected = specializationSlim.getSelected() || [];
            var changed = false;
            childValues.forEach(function (v) {
                if (selected.indexOf(v) === -1) {
                    selected.push(v);
                    changed = true;
                }
            });
            if (changed) {
                specializationSlim.setSelected(selected);
            }
        }, true);
    }
}

$(document).ready(function () {
    $('.input_tel').mask('+7 (000) 000-00-00');
});
